<?php
namespace SeixasTec\Rc;

use WHMCS\Database\Capsule;

/** Guarda o andamento de cada importação para retomar do ponto em que parou, sem criar o item duas vezes. */
class Importacoes
{
    public const TABELA = 'mod_seixastecrc_importacoes';

    /**
     * @param callable $criar    chama AddOrder e devolve a resposta
     * @param callable $validar  recebe o mesmo ID e o do pedido no WHMCS, e lança exceção se o item não for mais o da importação; roda antes de aceitar o pedido
     * @param callable $estado   recebe o ID e devolve campo => valor atual de tudo o que $concluir sobrescreve
     * @param array    $alvo     os mesmos campos, com o valor que $concluir grava
     * @param callable $concluir recebe os mesmos IDs e uma função que confere o item e executa a gravação passada a ela; pode ser repetida
     */
    public static function executar(string $chave, array $dados, callable $criar, string $campo, callable $validar, callable $estado, array $alvo, callable $concluir): int
    {
        $i = Capsule::table(self::TABELA)->where('chave', $chave)->first();
        if (!$i) {
            // Se a execução parar antes de anotar o item criado, ele é o que surgiu depois deste.
            $ultimo = (int) Capsule::table(self::itens($dados)[0])->max('id');
            Capsule::table(self::TABELA)->insert(['chave' => $chave, 'tentativa' => bin2hex(random_bytes(6)), 'dados' => json_encode($dados + ['ultimo' => $ultimo])]);
            try {
                $r = $criar();
            } catch (WhmcsRecusa $e) {
                // Qualquer outra exceção pode ter ocorrido depois de o pedido ser gravado: o registro fica para conferência.
                Capsule::table(self::TABELA)->where('chave', $chave)->delete();
                throw $e;
            }
            $id = (int) explode(',', (string) ($r[$campo] ?? $r['productids'] ?? ''))[0];
            Capsule::table(self::TABELA)->where('chave', $chave)->update(['ordem' => $r['orderid'], 'alvo' => $id ?: null]);
            if ($id) {
                self::anotar($chave, $estado($id));
            }
            $i = Capsule::table(self::TABELA)->where('chave', $chave)->first();
        }
        $escolha = fn(array $x) => array_diff_key($x, ['o' => 1, 'd' => 1, 'ultimo' => 1]);
        if ($escolha(json_decode($i->dados, true)) != $escolha($dados)) {
            throw new \RuntimeException("$chave: já existe uma importação incompleta com outro destino. Use Retomar ou Descartar.");
        }
        // Retomar lê a ResellerClub de novo: o que mudou desde a conferência é gravado e pede outra confirmação.
        $visto = fn(array $x) => array_intersect_key($x['o'] ?? $x['d'], array_flip(['pedido', 'cliente', 'customer', 'dominio', 'familia', 'status', 'expira']));
        if (($visto($dados)['pedido'] ?? null) != ($visto(json_decode($i->dados, true))['pedido'] ?? null)) {
            throw new \RuntimeException("$chave: o pedido na ResellerClub não é mais o da importação. Remova o pedido incompleto do WHMCS, descarte esta importação e recomece.");
        }
        if ($mudou = array_diff_assoc($visto($dados), $visto(json_decode($i->dados, true)))) {
            Capsule::table(self::TABELA)->where('chave', $chave)->update(['dados' => json_encode($dados + json_decode($i->dados, true))]);
            throw new \RuntimeException("$chave: mudou na ResellerClub desde a importação (" . implode(', ', array_keys($mudou)) . '). A lista foi atualizada; confira a situação e o vencimento e use Retomar de novo.');
        }
        if (!$i->alvo) {
            throw new \RuntimeException("$chave: a importação parou antes de registrar o item. Confira se há um pedido novo no WHMCS e descarte a importação para recomeçar.");
        }
        try {
            $validar((int) $i->alvo, (int) $i->ordem);
            self::semAjuste($chave, $estado((int) $i->alvo), $alvo);
            $situacao = fn() => Capsule::table('tblorders')->where('id', $i->ordem)->value('status');
            $ativo = fn() => $situacao() === 'Active' ?: throw new \RuntimeException('O pedido está "' . $situacao() . '" no WHMCS e não será ativado.');
            $gravar = function (callable $gravacao) use ($chave, $i, $estado, $alvo, $ativo) {
                $ativo();
                self::semAjuste($chave, $estado((int) $i->alvo), $alvo);
                try {
                    $gravacao();
                } finally {
                    self::avancar($chave, $estado((int) $i->alvo), $alvo);
                }
                $ativo(); // pode ter sido cancelado durante a gravação
                foreach ($estado((int) $i->alvo) as $campo => $valor) {
                    if ((string) $valor !== (string) $alvo[$campo]) {
                        throw new \RuntimeException("$campo ficou \"$valor\" no WHMCS depois da gravação, em vez de \"$alvo[$campo]\". Outro módulo ou gancho pode ter alterado o item.");
                    }
                }
            };
            if ($situacao() === 'Pending') {
                try {
                    Rc::whmcs('AcceptOrder', ['orderid' => $i->ordem, 'registrar' => Rc::REGISTRADOR, 'sendregistrar' => false, 'autosetup' => false, 'sendemail' => false]);
                } finally {
                    self::avancar($chave, $estado((int) $i->alvo), ['situação' => 'Active'] + $alvo); // aceitar o pedido só ativa o item
                }
            }
            $concluir((int) $i->alvo, (int) $i->ordem, $gravar);
        } catch (\Throwable $e) {
            throw new \RuntimeException("$chave: pedido #$i->ordem incompleto no WHMCS; corrija e use Retomar. " . $e->getMessage(), 0, $e);
        }
        Capsule::table(self::TABELA)->where('chave', $chave)->delete();
        return (int) $i->alvo;
    }

    /** Guarda como a importação deixou o item depois de cada passo dela. */
    private static function anotar(string $chave, array $valores): void
    {
        Capsule::table(self::TABELA)->where('chave', $chave)->update(['estado' => json_encode(array_map('strval', $valores))]);
    }

    /** Depois de uma gravação, só o valor que ela deveria deixar passa a ser dela; outro, surgido no meio, é ajuste do administrador. */
    private static function avancar(string $chave, array $atual, array $esperado): void
    {
        $deixado = json_decode((string) Capsule::table(self::TABELA)->where('chave', $chave)->value('estado'), true) ?: [];
        self::anotar($chave, array_filter($atual, fn($valor, $campo) => (string) $valor === (string) $esperado[$campo], ARRAY_FILTER_USE_BOTH) + $deixado);
    }

    /** Um valor que não veio da importação é ajuste do administrador, que a gravação apagaria. */
    private static function semAjuste(string $chave, array $atual, array $alvo): void
    {
        $deixado = json_decode((string) Capsule::table(self::TABELA)->where('chave', $chave)->value('estado'), true) ?: [];
        foreach ($atual as $campo => $valor) {
            if ((string) $valor !== (string) $alvo[$campo] && (string) $valor !== ($deixado[$campo] ?? null)) {
                throw new \RuntimeException("$campo foi alterado no WHMCS durante a importação (está \"$valor\"). Deixe \"$alvo[$campo]\", como na ResellerClub, retome e refaça o ajuste depois.");
            }
        }
    }

    /** Um pedido ou serviço com importação aberta não aceita outro vínculo. Sem o alvo registrado, vale o domínio. */
    public static function reservado(int $pedido, int $servico): bool
    {
        $dominio = strtolower((string) Capsule::table('tblhosting')->where('id', $servico)->value('domain'));
        foreach (self::abertas() as $chave => $i) {
            if (isset($i['dados']['o']) && ($chave === "pedido:$pedido" || (int) $i['alvo'] === $servico || (!$i['alvo'] && $i['dados']['o']['dominio'] === $dominio))) {
                return true;
            }
        }
        return false;
    }

    /** Importação ou contratação em aberto deste domínio: ainda não aparece entre os vínculos. */
    public static function emAberto(string $dominio): bool
    {
        foreach (self::abertas() as $i) {
            if ((($i['dados']['o'] ?? $i['dados']['d'] ?? [])['dominio'] ?? null) === $dominio) {
                return true;
            }
        }
        return in_array($dominio, array_column(Pedidos::pendentes(), 'dominio'), true);
    }

    public static function abertas(): array
    {
        return Capsule::table(self::TABELA)->get()->map(fn($i) => ['dados' => json_decode($i->dados, true)] + (array) $i)
            ->map(fn($i) => $i + ['faturas' => $i['alvo'] && isset($i['dados']['o']) ? Pedidos::cobrancas((int) $i['alvo']) : []])->keyBy('chave')->all();
    }

    /**
     * Consulta a ResellerClub de novo: dono, situação e vencimento podem ter mudado desde a interrupção.
     * $cobrancas: as que o administrador viu ao informar $aRenovar. Outra que surja durante a consulta interrompe a gravação.
     */
    public static function retomar(Api $api, string $chave, ?int $aRenovar = null, ?array $cobrancas = null): int
    {
        $i = self::abertas()[$chave] ?? throw new \RuntimeException('Importação não encontrada.');
        $d = $i['dados'];
        if (isset($d['d'])) {
            $dominios = new Dominios($api);
            return $dominios->importar($dominios->atual($d['d']['dominio']) ?? throw new \RuntimeException('Domínio não encontrado na ResellerClub.'), $d['pagamento']);
        }
        if ($i['alvo'] && Capsule::table(Pedidos::TABELA)->where('servico', $i['alvo'])->where('pedido', $d['o']['pedido'])->exists()) {
            self::descartar($chave); // só faltava apagar o registro
            return (int) $i['alvo'];
        }
        $pedidos = new Pedidos($api);
        $o = $pedidos->semVinculo()['pedidos'][$d['o']['pedido']] ?? throw new \RuntimeException('Pedido não encontrado entre os ativos sem vínculo na ResellerClub.');
        if ($i['alvo']) {
            $o['faturas'][$i['alvo']] = $cobrancas ?? $i['faturas'];
        }
        return $pedidos->importar($o, $d['produto'], $d['contas'], $d['pagamento'], $d['ciclo'], $d['cpuRam'], $aRenovar);
    }

    /** Descarte pedido pelo administrador: com o item ainda em aberto, o mesmo pedido poderia ser importado e cobrado outra vez. */
    public static function descartarRemovida(string $chave): void
    {
        $i = self::abertas()[$chave] ?? throw new \RuntimeException('Importação não encontrada.');
        $d = $i['dados'];
        [$tabela, $situacao] = self::itens($d);
        $q = Capsule::table($tabela)->whereNotIn($situacao, ['Cancelled', 'Terminated', 'Fraud', 'Expired', 'Transferred Away']);
        $i['ordem'] || $i['alvo']
            ? $q->where(fn($q) => $q->where('id', (int) $i['alvo'])->when($i['ordem'], fn($q) => $q->orWhere('orderid', $i['ordem'])))
            : $q->where('id', '>', $d['ultimo'] ?? 0)->where('userid', ($d['o'] ?? $d['d'])['cliente'])->where('domain', ($d['o'] ?? $d['d'])['dominio']);
        if ($item = $q->value('id')) {
            throw new \RuntimeException("o item #$item, criado por esta importação, continua em aberto no WHMCS e seria cobrado. Use Retomar, ou cancele ou exclua o item antes de descartar.");
        }
        self::descartar($chave);
    }

    /** Tabela do WHMCS em que a importação cria o item, e a coluna da situação. */
    private static function itens(array $dados): array
    {
        return isset($dados['d']) ? ['tbldomains', 'status'] : ['tblhosting', 'domainstatus'];
    }

    public static function descartar(string $chave): void
    {
        Capsule::table(self::TABELA)->where('chave', $chave)->delete();
    }
}
