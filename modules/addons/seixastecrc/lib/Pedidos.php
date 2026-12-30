<?php
namespace SeixasTec\Rc;

use WHMCS\Database\Capsule;

/**
 * Ciclo de vida de e-mail, cloud e revenda.
 * O pedido é localizado pela tabela de vínculo, nunca pelo domínio: assim um serviço
 * criado com o domínio de outro cliente não alcança o pedido desse cliente.
 */
class Pedidos
{
    public const TABELA = 'mod_seixastecrc_pedidos';
    public const FATURAS = 'mod_seixastecrc_faturas';
    private const ADICIONAIS = ['cpu' => 'cpu_1', 'ram' => 'ram_1'];
    public const ADICIONAIS_ATUAIS = ['nenhum' => 'Sem adicionais', 'cpu_1' => 'CPU', 'ram_1' => 'RAM', 'cpu_1,ram_1' => 'CPU e RAM'];

    /** Segundos antes de cada consulta que confere uma resposta incerta. Na API real, a contratação levou 4 s para terminar. */
    private const ESPERAS = [2, 3, 5];

    public function __construct(private Api $api)
    {
    }

    public static function vinculo(int $servico): object
    {
        $v = Capsule::table(self::TABELA)->where('servico', $servico)->first();
        if (!$v) {
            throw new \RuntimeException('Serviço sem vínculo com a ResellerClub. Use Addons > SeixasTec ResellerClub > Serviços.');
        }
        if (!$v->pedido) {
            throw new \RuntimeException('Contratação anterior sem confirmação. Resolva em Addons > SeixasTec ResellerClub > Serviços.');
        }
        if ((int) Capsule::table('tblhosting')->where('id', $servico)->value('userid') !== (int) $v->cliente) {
            throw new \RuntimeException('O serviço mudou de cliente no WHMCS. Mova o pedido na ResellerClub e reconcilie o dono em Addons > SeixasTec ResellerClub > Serviços.');
        }
        return $v;
    }

    private function remoto(string $familia, int $pedido): ?array
    {
        foreach ($this->api->buscar("$familia/search.json", ['order-id' => [$pedido]]) as $o) {
            if ((int) $o['orders.orderid'] === $pedido) {
                return $o;
            }
        }
        return null;
    }

    /** Vínculo cujo pedido ainda está na conta do cliente e é do domínio do serviço: o dono também pode mudar pelo painel da ResellerClub. */
    private function conferido(int $servico): object
    {
        $v = self::vinculo($servico);
        $o = $this->remoto($v->familia, (int) $v->pedido);
        if ((int) ($o['entity.customerid'] ?? 0) !== (int) $v->customer) {
            throw new \RuntimeException("O pedido {$v->pedido} não está mais na conta deste cliente na ResellerClub. Confira no painel e refaça o vínculo.");
        }
        $dominio = trim((string) Capsule::table('tblhosting')->where('id', $servico)->value('domain'));
        if (strcasecmp($o['entity.description'] ?? '', $dominio) !== 0) {
            throw new \RuntimeException("O pedido {$v->pedido} é de \"" . ($o['entity.description'] ?? '') . "\" na ResellerClub e o serviço está com \"$dominio\". Corrija o domínio no WHMCS ou refaça o vínculo.");
        }
        return $v;
    }

    /** Entrada única de tudo que o WHMCS pede: importação aberta, dono local, parâmetros recebidos e dono remoto. */
    private function abrir(array $p): object
    {
        self::semImportacao((int) $p['serviceid']);
        self::vinculo((int) $p['serviceid']);
        $v = $this->conferido((int) $p['serviceid']);
        self::atualizado($p); // por último: o cadastro pode mudar durante a consulta remota
        if (self::familia($p) !== $v->familia) {
            throw new \RuntimeException("O produto do serviço é de outra família que a do pedido {$v->pedido}. A ResellerClub não migra entre famílias: volte o produto no WHMCS ou refaça o vínculo.");
        }
        // O WHMCS monta os parâmetros antes de chamar o módulo: eles podem ser do dono anterior.
        return (int) $p['userid'] === (int) $v->cliente ? $v : throw new \RuntimeException('O serviço mudou de cliente depois que esta operação foi pedida. Nada foi enviado.');
    }

    private static function semImportacao(int $servico): void
    {
        if (Importacoes::reservado(0, $servico)) {
            throw new \RuntimeException("O serviço #$servico tem uma importação incompleta. Retome ou descarte em Addons > SeixasTec ResellerClub > Serviços.");
        }
    }

    /** O mesmo, sem operação pendente: exigido por tudo que altera o pedido. */
    private function livre(array $p): object
    {
        $v = $this->abrir($p);
        return $v->operacao === null ? $v : throw new \RuntimeException('Há uma operação sem confirmação neste serviço. Resolva em Addons > SeixasTec ResellerClub > Serviços.');
    }

    // ---- Operações que custam dinheiro ou não têm volta ----

    /**
     * Registra a operação antes do envio. Enquanto ela não for confirmada ou recusada,
     * nenhuma outra é enviada para o mesmo serviço. As condições repetem o que foi lido em $v:
     * se outra execução terminou no intervalo, esta não reserva e não envia. Depois da consulta
     * remota, os parâmetros são comparados de novo com o cadastro.
     */
    private function operar(array $p, object $v, string $tipo, array $dados, string $caminho, array $params): void
    {
        $this->conferido((int) $v->servico);
        self::atualizado($p);
        if ($tipo !== 'encerrar') {
            self::contratavel((int) $v->servico);
        }
        if ($tipo === 'renovar') {
            self::semRenovacaoAutomatica($v->familia); // a autorização pode ter saído durante as consultas
        }
        $op = self::operacao($tipo, $dados);
        $reserva = Capsule::table(self::TABELA)->whereNull('operacao');
        foreach (['servico', 'pedido', 'cliente', 'customer', 'familia', 'plano', 'contas', 'adicionais'] as $campo) {
            $reserva->where($campo, $v->$campo);
        }
        $reserva->whereExists(fn($q) => $q->from('tblhosting')->where('id', $v->servico)->where('userid', $v->cliente));
        if (isset($dados['item'])) {
            $reserva->whereExists(fn($q) => $q->from('tblinvoices')->join('tblinvoiceitems', 'tblinvoiceitems.invoiceid', '=', 'tblinvoices.id')
                ->where('tblinvoiceitems.id', $dados['item'])->where('tblinvoices.userid', $v->cliente)->where('tblinvoices.status', 'Paid')->where('tblinvoiceitems.type', 'Hosting')->where('tblinvoiceitems.relid', $v->servico));
            $reserva->whereNotExists(fn($q) => $q->from(self::FATURAS)->where('item', $dados['item'])->where('usada', 1));
        }
        if (!$reserva->update(['operacao' => $op])) {
            throw new \RuntimeException('O serviço ou a fatura mudou, ou há uma operação sem confirmação neste serviço. Resolva em Addons > SeixasTec ResellerClub > Serviços.');
        }
        try {
            $this->api->executar($caminho, $params);
        } catch (ApiException $e) {
            if ($e->getCode() !== 0) {
                Capsule::table(self::TABELA)->where('servico', $v->servico)->where('operacao', $op)->update(['operacao' => null]);
                throw $e;
            }
            $e = self::incerta($e);
            if ($tipo !== 'encerrar' || !$this->conferirIncerta((int) $v->servico, $tipo, $e, fn() => ($this->remoto($v->familia, (int) $v->pedido)['entity.currentstatus'] ?? '') === 'Deleted')) {
                throw $e;
            }
        }
        self::concluir((int) $v->servico, $op);
    }

    /** A mensagem original pode trazer texto da ResellerClub: daqui em diante, log e WHMCS recebem só o diagnóstico. */
    private static function incerta(ApiException $e, string $complemento = ''): ApiException
    {
        return new ApiException(Api::INCERTA . ' ' . $e->diagnostico() . $complemento, 0);
    }

    /**
     * Depois de uma resposta incerta, consulta por pouco tempo se a operação aconteceu. Só lê: nada é reenviado.
     * Devolve se $conferir provou a operação; sem prova, a pendência continua.
     */
    private function conferirIncerta(int $servico, string $tipo, \RuntimeException $motivo, callable $conferir): bool
    {
        $registrar = fn(string $texto) => logActivity("SeixasTec ResellerClub: $tipo no serviço #$servico ficou sem confirmação. $texto");
        $registrar($motivo->getMessage());
        try {
            foreach (self::ESPERAS as $segundos) {
                sleep($segundos);
                if ($conferir()) {
                    $registrar('A consulta à ResellerClub confirmou a operação.');
                    return true;
                }
            }
            $registrar('A consulta à ResellerClub não provou a operação. A pendência continua.');
        } catch (\RuntimeException $e) {
            $registrar('A consulta à ResellerClub não concluiu. ' . ($e instanceof ApiException ? $e->diagnostico() : $e->getMessage()) . ' A pendência continua.');
        }
        return false;
    }

    /** O pedido informado na resposta é o desta contratação e já está ativo. */
    private function contratou(int $pedido, string $familia, string $dominio, int $customer, array $antes): bool
    {
        $o = $this->remoto($familia, $pedido);
        return $o && !in_array($pedido, $antes, true) && strcasecmp($o['entity.description'], $dominio) === 0 && (int) $o['entity.customerid'] === $customer
            && $o['entity.currentstatus'] === 'Active' && !Capsule::table(self::TABELA)->where('pedido', $pedido)->exists();
    }

    /** O id distingue duas operações do mesmo serviço: quem resolve uma tela antiga não alcança a operação nova. */
    private static function operacao(string $tipo, array $dados): string
    {
        return json_encode(['id' => bin2hex(random_bytes(6)), 'tipo' => $tipo, 'desde' => date('Y-m-d H:i')] + $dados);
    }

    /** Pedidos do domínio na família, em qualquer situação: ID => registro. */
    private function todosDoDominio(string $familia, string $dominio): array
    {
        return array_column(array_filter($this->api->buscar("$familia/search.json", ['domain-name' => $dominio]), fn($o) => strcasecmp($o['entity.description'], $dominio) === 0), null, 'orders.orderid');
    }

    /** IDs dos pedidos que não foram excluídos. */
    private static function abertos(array $pedidos): array
    {
        return array_keys(array_filter($pedidos, fn($o) => !in_array($o['entity.currentstatus'], ['Deleted', 'Archived'], true)));
    }

    /** Nenhum pedido aberto do domínio na família: outro seria compra repetida. Devolve os IDs dos excluídos. */
    private function semPedido(string $familia, string $dominio): array
    {
        $pedidos = $this->todosDoDominio($familia, $dominio);
        if ($abertos = self::abertos($pedidos)) {
            throw new \RuntimeException('O domínio já tem na ResellerClub o pedido ' . implode(', ', $abertos) . ' desta família. Nada foi enviado: vincule-o em Addons > SeixasTec ResellerClub > Serviços.');
        }
        return array_keys($pedidos);
    }

    /** A API não documenta como desligar a renovação automática do Cloud Hosting: com ela ligada, a fatura paga compraria um segundo período. */
    private static function semRenovacaoAutomatica(string $familia): void
    {
        if (str_starts_with($familia, 'cloudsites/') && !Rc::ligado('cloud_manual')) {
            throw new \RuntimeException('Confirme na configuração do addon que a renovação automática do Cloud Hosting está desligada na ResellerClub. Nada foi enviado.');
        }
    }

    private static function concluir(int $servico, string $gravada): void
    {
        $op = json_decode($gravada, true);
        Capsule::connection()->transaction(function () use ($servico, $gravada, $op) {
            $q = Capsule::table(self::TABELA)->where('servico', $servico)->where('operacao', $gravada);
            if (!$q->lockForUpdate()->first()) {
                throw new \RuntimeException('Esta operação já foi resolvida.');
            }
            if ($op['tipo'] === 'encerrar') {
                logActivity("SeixasTec ResellerClub: pedido {$q->value('pedido')} do serviço #$servico encerrado.");
                $q->delete();
                return;
            }
            $mudanca = ['operacao' => null];
            if ($op['tipo'] === 'renovar') {
                self::consumirFaturas($servico, [$op['item']]);
            } elseif ($op['tipo'] === 'contas') {
                $mudanca['contas'] = $op['alvo'];
            } elseif ($op['tipo'] === 'adicional') {
                $mudanca['adicionais'] = ltrim($q->value('adicionais') . ',' . $op['alvo'], ',');
            }
            $q->update($mudanca);
        });
    }

    /** "servico-id da operação" => dados. */
    public static function pendentes(): array
    {
        return Capsule::table(self::TABELA)->whereNotNull('operacao')->get()
            ->map(fn($v) => json_decode($v->operacao, true) + ['servico' => $v->servico, 'familia' => $v->familia, 'vinculo' => $v->pedido, 'gravada' => $v->operacao])->keyBy(fn($o) => "{$o['servico']}-{$o['id']}")->all();
    }

    /** A trava é a mesma do envio: uma operação que ainda espera a resposta não pode ser resolvida. */
    public function resolver(string $chave, bool $aconteceu): void
    {
        Rc::exclusivo('servico:' . (int) $chave, fn() => $this->resolverPendencia($chave, $aconteceu));
    }

    /** Decisão do administrador depois de conferir no painel da ResellerClub. */
    private function resolverPendencia(string $chave, bool $aconteceu): void
    {
        $op = self::pendentes()[$chave] ?? throw new \RuntimeException('Esta operação não está mais pendente.');
        $servico = (int) $op['servico'];
        $q = Capsule::table(self::TABELA)->where('servico', $servico)->where('operacao', $op['gravada']);
        $v = (clone $q)->first() ?? throw new \RuntimeException('Esta operação não está mais pendente.');
        if ($op['tipo'] === 'criar') {
            if ($aconteceu && !Capsule::table('tblhosting')->where('id', $servico)->whereIn('domainstatus', ['Pending', 'Active', 'Suspended'])->exists()) {
                // Serviço excluído, cancelado ou encerrado: não há a que vincular: a confirmação devolve o pedido à lista, para outro destino.
                // A cobrança já virou pedido: se o serviço for reaberto, ela não contrata de novo.
                Capsule::connection()->transaction(function () use ($q, $servico, $op) {
                    if ($q->whereNull('pedido')->delete()) {
                        self::consumirFaturas($servico, $op['faturas']);
                    }
                });
                return;
            }
            if ($aconteceu) {
                throw new \RuntimeException('Vincule o pedido na lista de pedidos sem serviço, abaixo.');
            }
            if ($novos = self::abertos($this->todosDoDominio($v->familia, $op['dominio']))) {
                throw new \RuntimeException('O pedido ' . implode(', ', $novos) . " existe na ResellerClub para {$op['dominio']}. Vincule-o em vez de liberar.");
            }
            $q->whereNull('pedido')->delete();
        } elseif ($aconteceu) {
            self::concluir($servico, $op['gravada']);
        } elseif ($op['tipo'] === 'renovar' && $this->vencimento($v) > $op['vencimento']) {
            throw new \RuntimeException('O vencimento já avançou na ResellerClub: a renovação aconteceu.');
        } else {
            $q->update(['operacao' => null]);
        }
    }

    // ---- Faturas: cada uma paga no máximo uma renovação ----

    /**
     * ID do item => ID da fatura, na ordem em que foram cobrados. O controle é por item: dividir ou juntar faturas muda
     * o número da fatura, não o item.
     * Só as do dono atual: depois de uma transferência, o WHMCS mantém as anteriores na conta do antigo.
     */
    private static function pagas(int $servico): array
    {
        return array_map(fn($i) => $i->invoiceid, array_filter(self::itens($servico), fn($i) => $i->status === 'Paid'));
    }

    /** Itens ainda não usados, com a situação lida na mesma consulta. O rascunho conta: depois de publicado, ele cobra este mesmo período. */
    private static function itens(int $servico): array
    {
        return Capsule::table('tblinvoiceitems')->join('tblinvoices', 'tblinvoices.id', '=', 'tblinvoiceitems.invoiceid')
            ->where('tblinvoices.userid', Capsule::table('tblhosting')->where('id', $servico)->value('userid'))
            ->where('tblinvoiceitems.type', 'Hosting')->where('tblinvoiceitems.relid', $servico)
            ->whereNotIn('tblinvoices.status', ['Cancelled', 'Refunded'])
            ->whereNotIn('tblinvoiceitems.id', Capsule::table(self::FATURAS)->where('servico', $servico)->where('usada', 1)->pluck('item')->all())
            ->orderBy('tblinvoiceitems.id')->get(['tblinvoiceitems.id', 'tblinvoiceitems.invoiceid', 'tblinvoices.status'])->keyBy('id')->all();
    }

    /** O que o administrador precisa classificar ao vincular. A fatura em aberto entra: paga depois, a da contratação já feita não pode renovar. */
    public static function cobrancas(int $servico): array
    {
        // As da contratação sem confirmação já têm destino: são usadas quando o pedido dela for vinculado.
        $op = json_decode((string) Capsule::table(self::TABELA)->where('servico', $servico)->whereNull('pedido')->value('operacao'), true);
        // A situação vai junto: a que foi paga depois de o administrador ver a lista pede outra conferência.
        return array_map(fn($i) => $i->invoiceid . ($i->status === 'Paid' ? ' (paga)' : ' (não paga)'), array_diff_key(self::itens($servico), array_flip($op['faturas'] ?? [])));
    }

    private static function consumirFaturas(int $servico, array $itens): void
    {
        foreach ($itens as $item) {
            Capsule::table(self::FATURAS)->updateOrInsert(['item' => $item], ['servico' => $servico, 'usada' => 1]);
        }
    }

    /** O período cobrado é o do ciclo no momento em que a fatura nasce: o ciclo do serviço pode mudar antes da renovação. */
    public static function registrarFatura(int $fatura): void
    {
        $itens = Capsule::table('tblinvoiceitems')->join('tblhosting', 'tblhosting.id', '=', 'tblinvoiceitems.relid')->join('tblproducts', 'tblproducts.id', '=', 'tblhosting.packageid')
            ->where('tblinvoiceitems.invoiceid', $fatura)->where('tblinvoiceitems.type', 'Hosting')->where('tblproducts.servertype', 'seixastecrc')->get(['tblinvoiceitems.id', 'tblhosting.id as servico', 'tblhosting.billingcycle', 'tblhosting.domainstatus', 'tblproducts.proratabilling']);
        foreach ($itens as $i) {
            if (isset(Rc::CICLOS[$i->billingcycle])) {
                // Só a primeira cobrança é proporcional: 0 marca que ela não corresponde a meses inteiros.
                $proporcional = $i->proratabilling && $i->domainstatus === 'Pending';
                Capsule::table(self::FATURAS)->insertOrIgnore(['item' => $i->id, 'servico' => $i->servico, 'meses' => $proporcional ? 0 : Rc::CICLOS[$i->billingcycle]]);
            }
        }
    }

    private static function mesesFaturados(int $servico, int $item): ?int
    {
        return Capsule::table(self::FATURAS)->where('servico', $servico)->where('item', $item)->value('meses');
    }

    private function vencimento(object $v): int
    {
        $d = $this->api->get("$v->familia/details.json", ['order-id' => $v->pedido]);
        return Rc::id(is_array($d) ? $d['endtime'] ?? null : null) ?? throw new \RuntimeException('A ResellerClub não informou o vencimento do pedido.');
    }

    private static function familia(array $p): string
    {
        return isset(Rc::FAMILIAS[$p['configoption1'] ?? '']) ? $p['configoption1'] : throw new \RuntimeException('Produto ResellerClub não configurado.');
    }

    private static function meses(int $servico): int
    {
        return self::mesesDoCiclo((string) Capsule::table('tblhosting')->where('id', $servico)->value('billingcycle'));
    }

    private static function mesesDoCiclo(string $ciclo): int
    {
        return Rc::CICLOS[$ciclo] ?? throw new \RuntimeException("Ciclo \"$ciclo\" não é aceito pela ResellerClub.");
    }

    public static function contas(array $p): int
    {
        return max(1, (int) ($p['configoption3'] ?? 1)) + max(0, (int) ($p['configoptions']['contas'] ?? 0));
    }

    /** Compara os parâmetros recebidos com o cadastro vigente: cliente, domínio, produto e opções podem ter mudado desde que o WHMCS os montou. */
    private static function atualizado(array $p): void
    {
        $s = Capsule::table('tblhosting')->join('tblproducts', 'tblproducts.id', '=', 'tblhosting.packageid')->where('tblhosting.id', $p['serviceid'])
            ->first(['tblhosting.userid', 'tblhosting.domain', 'tblhosting.packageid', 'tblproducts.servertype', 'tblproducts.configoption1', 'tblproducts.configoption2', 'tblproducts.configoption3']);
        if (!$s || $s->servertype !== 'seixastecrc' || (int) ($p['pid'] ?? $s->packageid) !== (int) $s->packageid || (int) $s->userid !== (int) $p['userid'] || strcasecmp(trim($s->domain), trim((string) $p['domain'])) !== 0
            || (string) $s->configoption1 !== (string) $p['configoption1'] || (string) $s->configoption2 !== (string) $p['configoption2']
            || (Rc::ehEmail((string) $s->configoption1) && self::contas($p) !== max(1, (int) $s->configoption3) + self::cobrado((int) $p['serviceid'], 'contas'))
            || (!Rc::ehEmail((string) $s->configoption1) && array_filter(array_keys(self::ADICIONAIS), fn($x) => !empty($p['configoptions'][$x]) !== self::cobrado((int) $p['serviceid'], $x) > 0))) {
            throw new \RuntimeException('O cliente, o domínio, o produto ou as opções do serviço mudaram. Nada foi enviado; repita a operação.');
        }
    }

    /** O WHMCS cobra quantidade x preço, e cada serviço corresponde a um pedido só: a quantidade não compraria nada a mais. */
    private static function unitario(int $servico): void
    {
        $qtd = (int) (Capsule::table('tblhosting')->where('id', $servico)->first()->qty ?? 1);
        if ($qtd > 1) {
            throw new \RuntimeException("O serviço #$servico está com quantidade $qtd, e o addon só contrata uma unidade por serviço. Deixe 1 e desligue Allow Multiple Quantities no produto. Nada foi enviado.");
        }
    }

    /** Cancelado durante a operação não compra. Encerrar continua permitido. */
    private static function contratavel(int $servico, array $situacoes = ['Pending', 'Active', 'Suspended']): void
    {
        self::unitario($servico);
        $situacao = Capsule::table('tblhosting')->where('id', $servico)->value('domainstatus');
        if (!in_array($situacao, $situacoes, true)) {
            throw new \RuntimeException("O serviço está \"$situacao\" no WHMCS. Nada foi enviado.");
        }
    }

    /** Uma contratação ou importação em aberto pode já ser o pedido deste domínio, mesmo que seja de outro serviço. */
    private static function semConcorrente(int $servico, string $familia, string $dominio): void
    {
        foreach (self::pendentes() as $op) {
            if ($op['tipo'] === 'criar' && (int) $op['servico'] !== $servico && $op['familia'] === $familia && $op['dominio'] === $dominio) {
                throw new \RuntimeException("Há uma contratação sem confirmação de $dominio no serviço #{$op['servico']}. Resolva em Addons > SeixasTec ResellerClub > Serviços.");
            }
        }
        foreach (Importacoes::abertas() as $i) {
            if (($i['dados']['o']['familia'] ?? '') === $familia && $i['dados']['o']['dominio'] === $dominio) {
                throw new \RuntimeException("Há uma importação incompleta de $dominio. Retome ou descarte em Addons > SeixasTec ResellerClub > Serviços.");
            }
        }
    }

    /** Domínio que ainda precisa ir para a conta do dono dele no WHMCS: a movimentação levaria junto o serviço novo. */
    private function semMovimentacao(string $dominio): array
    {
        $dominios = new Dominios($this->api);
        $dominios->semMovimento($dominio);
        [$donos, $dono] = $visto = self::titulares($dominio);
        if (count($donos) > 1) {
            throw new \RuntimeException("$dominio está ativo no WHMCS em mais de um cliente (#" . implode(', #', $donos) . '). Deixe só o cadastro correto como ativo e repita. Nada foi enviado.');
        }
        if (!$dono) {
            return $visto;
        }
        $conta = $dominios->atual($dominio)['customer'] ?? throw new \RuntimeException("$dominio está ativo no WHMCS com o registrador ResellerClub, mas não foi encontrado na sua conta de revenda. Se ele saiu de lá, corrija o registrador ou a situação na ficha do domínio (cliente #$dono) e repita. Nada foi enviado.");
        if ($conta !== Clientes::vinculado((int) $dono)) {
            throw new \RuntimeException("$dominio está na conta $conta da ResellerClub, que não é a do dono dele no WHMCS (cliente #$dono). Conclua a movimentação em Addons > SeixasTec ResellerClub > Domínios. Nada foi enviado.");
        }
        return $visto;
    }

    /** Clientes com o domínio ativo no WHMCS e o que o tem com o registrador ResellerClub. */
    private static function titulares(string $dominio): array
    {
        return [Dominios::donos($dominio), (int) Capsule::table('tbldomains')->where('domain', $dominio)->where('registrar', Rc::REGISTRADOR)->where('status', 'Active')->value('userid')];
    }

    public function criar(array $p): void
    {
        $servico = (int) $p['serviceid'];
        $familia = self::familia($p);
        $dominio = strtolower(trim((string) $p['domain']));
        if (!filter_var($dominio, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) || !str_contains($dominio, '.')) {
            throw new \RuntimeException('Informe um domínio válido no serviço.');
        }
        self::semImportacao($servico);
        self::atualizado($p);
        self::contratavel($servico, ['Pending', 'Active']); // o pedido nasceria ativo
        if (Capsule::table(self::TABELA)->where('servico', $servico)->exists()) {
            $this->repetirContratacao($p, $familia, $dominio);
            return;
        }
        self::semRenovacaoAutomatica($familia);
        self::semProporcional($servico);
        $periodo = function () use ($servico) {
            // Cada item compra o próprio período. Vale o pago mais antigo; sem nenhum pago, só se não houver dúvida.
            $itens = self::itens($servico);
            $abertas = array_map(fn($i) => $i->invoiceid, $itens);
            $paga = array_key_first(array_filter($itens, fn($i) => $i->status === 'Paid'));
            $item = $paga ?? array_key_first($abertas);
            if (count($abertas) > 1 && $paga === null) {
                throw new \RuntimeException('Há mais de uma cobrança em aberto deste serviço e nenhuma paga: #' . implode(', #', $abertas) . '. Receba ou cancele a que não é da contratação.');
            }
            // Sem fatura, só o serviço que nunca foi cobrado: cobrança usada, cancelada ou estornada não autoriza outra compra.
            if ($item === null && (Capsule::table(self::FATURAS)->where('servico', $servico)->exists() || Capsule::table('tblinvoiceitems')->where('type', 'Hosting')->where('relid', $servico)->exists())) {
                throw new \RuntimeException('As cobranças deste serviço já foram usadas em outra contratação ou renovação, canceladas ou estornadas. Gere uma fatura nova, ou vincule o pedido que já existe.');
            }
            if ($item === null) {
                return [[], self::meses($servico)];
            }
            return [[$item], self::mesesInteiros(self::mesesFaturados($servico, $item), $abertas[$item]) ?? throw new \RuntimeException("O período cobrado na fatura #{$abertas[$item]} não foi registrado: ela é um rascunho ainda não publicado, ou é anterior ao addon ou ao módulo do produto. Publique o rascunho, ou cancele-a e gere outra, ou contrate pelo painel e vincule o pedido.")];
        };
        [$faturas, $meses] = $periodo();
        $email = Rc::ehEmail($familia);
        $dados = ['domain-name' => $dominio, 'months' => $meses, 'invoice-option' => 'NoInvoice'];
        if ($email) {
            $dados += ['no-of-accounts' => self::contas($p), 'auto-renew' => false];
        } else {
            $dados += ['plan-id' => $p['configoption2'] ?: throw new \RuntimeException('Produto sem ID de plano.')];
            if (str_starts_with($familia, 'resellerhosting/')) {
                $dados += ['auto-renew' => false];
            }
        }
        $dados['customer-id'] = (new Clientes($this->api))->garantir((int) $p['userid']);

        $op = '';
        // Reserva antes da compra: a chave única impede contratar duas vezes o mesmo serviço; a trava, o mesmo domínio por outro serviço.
        $reservar = function (array $linha) use ($servico, $familia, $dominio, $faturas, &$op) {
            self::semConcorrente($servico, $familia, $dominio);
            if (Capsule::table(self::TABELA)->where('servico', $servico)->exists()) {
                return false;
            }
            $this->semMovimentacao($dominio);
            $this->semPedido($familia, $dominio);
            $op = self::operacao('criar', ['dominio' => $dominio, 'faturas' => $faturas]);
            return Capsule::table(self::TABELA)->insert($linha + ['operacao' => $op]);
        };
        $reservou = Rc::exclusivo("dominio:$dominio", fn() => $reservar(['servico' => $servico, 'cliente' => (int) $p['userid'], 'familia' => $familia, 'plano' => self::plano($familia, $p['configoption2']), 'conta' => $this->api->conta(), 'customer' => $dados['customer-id'], 'contas' => $email ? $dados['no-of-accounts'] : null]));
        if (!$reservou) {
            $this->repetirContratacao($p, $familia, $dominio);
            return;
        }
        $reserva = fn() => Capsule::table(self::TABELA)->where('servico', $servico)->where('operacao', $op);
        try {
            $titulares = $this->semMovimentacao($dominio); // o domínio pode ter mudado de cliente durante as consultas
            // Última consulta antes do envio: um pedido desta lista não é a compra.
            $antes = $this->semPedido($familia, $dominio);
            Capsule::connection()->transaction(function () use ($p, $servico, $periodo, $faturas, $meses, $dominio, $titulares) {
                // Com a linha travada, dono, produto, domínio, situação e cobrança são conferidos no mesmo instante, sem edição no meio.
                Capsule::table('tblhosting')->where('id', $servico)->lockForUpdate()->first();
                if ($periodo() !== [$faturas, $meses]) {
                    throw new \RuntimeException('A fatura ou o ciclo do serviço mudou. Nada foi enviado; repita a operação.');
                }
                if (self::titulares($dominio) !== $titulares) {
                    throw new \RuntimeException("$dominio mudou de cliente, registrador ou situação no WHMCS durante a consulta. Nada foi enviado; repita a operação.");
                }
                self::semProporcional($servico);
                self::semRenovacaoAutomatica(self::familia($p));
                self::contratavel($servico, ['Pending', 'Active']);
                self::atualizado($p);
            });
        } catch (\RuntimeException $e) {
            $reserva()->delete();
            throw $e;
        }
        try {
            $r = $this->api->executar("$familia/add.json", $dados);
        } catch (ApiException $e) {
            if ($e->getCode() !== 0) {
                $reserva()->delete();
                throw $e;
            }
            $informado = $e->pedido;
            $incerta = self::incerta($e, $informado ? " Pedido informado na resposta: $informado." : '');
        }
        $pedido = Rc::id(is_array($r ?? null) ? $r['entityid'] ?? null : null);
        if (!$pedido) {
            $incerta ??= new \RuntimeException('A ResellerClub respondeu à contratação sem informar o pedido. Resolva em Addons > SeixasTec ResellerClub > Serviços. Campos recebidos: ' . Api::campos($r) . '.');
            // Só o número vindo na resposta identifica a compra: um pedido novo do domínio pode ter sido feito por fora.
            if (empty($informado) || !$this->conferirIncerta($servico, 'criar', $incerta, fn() => $this->contratou($informado, $familia, $dominio, (int) $dados['customer-id'], $antes))) {
                throw $incerta;
            }
            $pedido = $informado;
        }
        Capsule::connection()->transaction(function () use ($reserva, $pedido, $servico, $faturas) {
            if (!$reserva()->update(['pedido' => $pedido, 'operacao' => null])) {
                throw new \RuntimeException("O pedido $pedido foi contratado, mas a reserva do serviço #$servico já tinha sido resolvida. Confira o vínculo.");
            }
            self::consumirFaturas($servico, $faturas);
        });
        $this->adicionais($p);
    }

    /** O serviço já tem vínculo: conclui o que faltava, sem contratar de novo e sem olhar faturas. */
    private function repetirContratacao(array $p, string $familia, string $dominio): void
    {
        $servico = (int) $p['serviceid'];
        $v = $this->livre($p);
        $o = $this->remoto($familia, (int) $v->pedido);
        self::atualizado($p);
        if (self::plano($familia, $v->plano) !== self::plano($familia, $p['configoption2']) || (Rc::ehEmail($familia) && (int) $v->contas !== self::contas($p))
            || strcasecmp($o['entity.description'] ?? '', $dominio) !== 0 || (int) ($o['entity.customerid'] ?? 0) !== (int) $v->customer || Capsule::table('tblhosting')->where('id', $servico)->value('domainstatus') !== 'Pending') {
            throw new \RuntimeException("Serviço já vinculado ao pedido {$v->pedido}.");
        }
        self::ativo($o);
        $this->adicionais($p);
    }

    /** Fatura proporcional não paga meses inteiros, mesmo que o produto mude depois. */
    private static function mesesInteiros(?int $meses, int $fatura): ?int
    {
        return $meses !== 0 ? $meses : throw new \RuntimeException("A fatura #$fatura é proporcional, e a ResellerClub só vende meses inteiros. Contrate pelo painel e vincule o pedido.");
    }

    private static function semProporcional(int $servico): void
    {
        if (Capsule::table('tblhosting')->join('tblproducts', 'tblproducts.id', '=', 'tblhosting.packageid')->where('tblhosting.id', $servico)->value('tblproducts.proratabilling')) {
            throw new \RuntimeException('O produto usa cobrança proporcional, e a ResellerClub só vende meses inteiros. Desligue Prorata Billing no produto ou contrate pelo painel e vincule o pedido.');
        }
    }

    /** Pedido suspenso não conta como contratação concluída: o WHMCS ativaria o serviço. */
    private static function ativo(array $o): bool
    {
        return ($o['entity.currentstatus'] ?? '') === 'Active' ?: throw new \RuntimeException("O pedido {$o['orders.orderid']} está \"" . ($o['entity.currentstatus'] ?? '') . '" na ResellerClub. Regularize no painel antes de concluir a contratação.');
    }

    /** E-mail não tem plano, só quantidade de contas: um valor deixado no campo do produto não conta. */
    private static function plano(string $familia, mixed $plano): string
    {
        return Rc::ehEmail($familia) ? '' : (string) $plano;
    }

    /** A fatura cobra o que está no WHMCS: renovar o pedido com outro plano ou quantidade entregaria outra coisa. */
    private static function aplicado(array $p, object $v): void
    {
        $adicionais = array_values(array_intersect_key(self::ADICIONAIS, array_filter($p['configoptions'] ?? [])));
        $atuais = array_values(array_intersect(self::ADICIONAIS, explode(',', $v->adicionais)));
        if (self::plano($v->familia, $v->plano) !== self::plano($v->familia, $p['configoption2']) || (Rc::ehEmail($v->familia) ? (int) $v->contas !== self::contas($p) : str_starts_with($v->familia, 'cloudsites/') && $adicionais !== $atuais)) {
            throw new \RuntimeException('O plano, as contas ou os adicionais do serviço ainda não foram aplicados na ResellerClub. Execute a alteração de pacote antes de renovar.');
        }
    }

    public function renovar(array $p): void
    {
        $servico = (int) $p['serviceid'];
        $v = $this->abrir($p);
        $op = $v->operacao ? json_decode($v->operacao, true) : null;
        if (($op['tipo'] ?? '') === 'renovar' && $this->vencimento($v) > $op['vencimento']) {
            $this->conferido($servico);
            self::concluir($servico, $v->operacao); // a tentativa anterior foi executada: o vencimento já avançou
            if (!self::pagas($servico)) {
                return;
            }
            $v = self::vinculo($servico);
        }
        $pagas = self::pagas($servico);
        $item = array_key_first($pagas) ?? throw new \RuntimeException('Nenhuma fatura paga aguardando renovação neste serviço. Para renovar sem fatura, use o painel da ResellerClub.');
        $meses = self::mesesInteiros(self::mesesFaturados($servico, $item), $pagas[$item]) ?? throw new \RuntimeException("O período cobrado na fatura #{$pagas[$item]} não foi registrado. Em Addons > SeixasTec ResellerClub > Serviços, remova o vínculo local e vincule de novo informando as faturas a renovar.");
        self::aplicado($p, $v);
        self::semRenovacaoAutomatica($v->familia);
        $dados = ['order-id' => $v->pedido, 'months' => $meses, 'invoice-option' => 'NoInvoice'];
        if (!str_starts_with($v->familia, 'cloudsites/')) {
            $dados['auto-renew'] = false;
        }
        $this->operar($p, $v, 'renovar', ['item' => $item, 'vencimento' => $this->vencimento($v)], "$v->familia/renew.json", $dados);
    }

    public function suspender(array $p): void
    {
        $this->api->executar('orders/suspend.json', ['order-id' => $this->livre($p)->pedido, 'reason' => $p['suspendreason'] ?? '' ?: 'Suspenso pelo WHMCS']);
    }

    public function reativar(array $p): void
    {
        $this->api->executar('orders/unsuspend.json', ['order-id' => $this->livre($p)->pedido]);
    }

    public function encerrar(array $p): void
    {
        $v = $this->livre($p);
        $this->operar($p, $v, 'encerrar', [], "$v->familia/delete.json", ['order-id' => $v->pedido]);
    }

    public function trocarSenha(array $p): void
    {
        $v = $this->livre($p);
        if (Rc::ehEmail($v->familia)) {
            throw new \RuntimeException('A API não troca senha de pedidos de e-mail; cada caixa tem a sua, trocada na página do serviço na área do cliente.');
        }
        $this->api->executar("$v->familia/change-password.json", ['order-id' => $v->pedido, 'new-passwd' => $p['password']]);
    }

    public function alterar(array $p): void
    {
        $v = $this->livre($p);
        if (Rc::ehEmail($v->familia)) {
            $alvo = self::contas($p);
            $diferenca = $alvo - ($v->contas ?? throw new \RuntimeException('Quantidade de contas atual desconhecida. Refaça o vínculo informando as contas.'));
            if ($diferenca > 0) {
                $this->operar($p, $v, 'contas', ['alvo' => $alvo], "$v->familia/add-email-account.json", ['order-id' => $v->pedido, 'no-of-accounts' => $diferenca, 'invoice-option' => 'NoInvoice']);
            } elseif ($diferenca < 0) {
                $this->operar($p, $v, 'contas', ['alvo' => $alvo], "$v->familia/delete-email-account.json", ['order-id' => $v->pedido, 'no-of-accounts' => -$diferenca]);
            }
        } elseif ($v->plano === (string) $p['configoption2']) {
            $this->adicionais($p);
        } else {
            // resellerhosting/.../modify.json exige um prazo inteiro em meses no plano novo; o WHMCS cobra só a diferença até o vencimento, e a revenda pagaria o resto.
            throw new \RuntimeException('O addon não troca o plano. Troque pelo painel da ResellerClub e refaça o vínculo em Addons > SeixasTec ResellerClub > Serviços. Nada foi enviado.');
        }
    }

    /** CPU e RAM adicionais do Cloud Hosting, pelas opções configuráveis "cpu|..." e "ram|...". */
    private function adicionais(array $p): bool
    {
        $v = self::vinculo((int) $p['serviceid']);
        if (!str_starts_with($v->familia, 'cloudsites/')) {
            return false;
        }
        self::atualizado($p);
        $quer = array_values(array_intersect_key(self::ADICIONAIS, array_filter($p['configoptions'] ?? [])));
        $falta = fn(object $v) => array_diff($quer, explode(',', $v->adicionais));
        if (array_diff(array_filter(explode(',', $v->adicionais)), $quer)) {
            // shortcut: remover exige o addon-id, cujo campo a documentação não descreve; implementar após ver um details.json real.
            throw new \RuntimeException('Remova CPU/RAM adicional pelo painel da ResellerClub.');
        }
        while ($adicional = current($falta($v))) {
            $this->operar($p, $v, 'adicional', ['alvo' => $adicional], "$v->familia/addon/add.json", ['order-id' => $v->pedido, 'addon' => $adicional, 'invoice-option' => 'NoInvoice']);
            $v = self::vinculo((int) $v->servico);
            $mudou = true;
        }
        return $mudou ?? false;
    }

    public function detalhes(array $p): array
    {
        $v = $this->abrir($p);
        return (array) $this->api->get("$v->familia/details.json", ['order-id' => $v->pedido]) + ['pedido' => $v->pedido];
    }

    /** @return array<array{type:string,host:string,value:string}> */
    public function dns(array $p): array
    {
        $v = $this->abrir($p);
        if (str_starts_with($v->familia, 'resellerhosting/')) {
            return [];
        }
        $r = $this->api->get("$v->familia/dns-record.json", ['order-id' => $v->pedido]);
        return array_values(array_filter((array) $r, fn($l) => is_array($l) && isset($l['type'], $l['value'])));
    }

    private static function exigirAtivo(int $servico): void
    {
        if (Capsule::table('tblhosting')->where('id', $servico)->value('domainstatus') !== 'Active') {
            throw new \RuntimeException('O serviço não está ativo no WHMCS: o cliente não gerencia nem abre o painel.');
        }
    }

    /** Vínculo conferido de um serviço de e-mail ativo, para gerenciar as contas dele. */
    public function email(array $p, bool $semPendencia = false): object
    {
        $v = $semPendencia ? $this->livre($p) : $this->abrir($p);
        if (!Rc::ehEmail($v->familia)) {
            throw new \RuntimeException('O serviço não é de e-mail.');
        }
        self::exigirAtivo((int) $v->servico);
        return $v;
    }

    /** Repete a conferência local depois das consultas remotas e antes do envio. */
    public function inalterado(array $p, object $v): void
    {
        if (self::vinculo((int) $v->servico) != $v) {
            throw new \RuntimeException('O vínculo do serviço mudou durante a operação. Nada foi enviado.');
        }
        self::atualizado($p);
        self::exigirAtivo((int) $v->servico);
    }

    /** Endereço de entrada única no painel do cliente. O token vale 120 segundos. */
    public function entrar(array $p, string $ip): string
    {
        $v = $this->abrir($p);
        if (Rc::ehEmail($v->familia)) {
            throw new \RuntimeException('Serviço de e-mail é gerenciado na página do serviço: o painel da ResellerClub não é aberto.');
        }
        self::exigirAtivo((int) $v->servico); // o token abre a conta inteira do cliente, não só este pedido
        $token = $this->api->get('customers/generate-login-token.json', ['customer-id' => $v->customer, 'ip' => $ip]);
        if (!is_string($token) || $token === '') {
            throw new \RuntimeException('A ResellerClub não devolveu o token de acesso.');
        }
        $painel = rtrim(Rc::config('painel'), '/');
        if (!str_starts_with($painel, 'https://')) {
            throw new \RuntimeException('O endereço do painel do cliente precisa começar com https://.');
        }
        return "$painel/servlet/AutoLoginServlet?" . http_build_query(['userLoginId' => $token, 'role' => 'customer']);
    }

    // ---- Importação ----

    /** Serviços em aberto do cliente, neste domínio e família, ainda sem vínculo. */
    private static function soltos(string $familia, int $cliente, string $dominio): array
    {
        return Capsule::table('tblhosting')->join('tblproducts', 'tblproducts.id', '=', 'tblhosting.packageid')
            ->where('tblproducts.servertype', 'seixastecrc')->where('tblproducts.configoption1', $familia)
            ->where('tblhosting.userid', $cliente)->where('tblhosting.domain', $dominio)->whereIn('tblhosting.domainstatus', ['Pending', 'Active', 'Suspended'])
            ->whereNotIn('tblhosting.id', Capsule::table(self::TABELA)->pluck('servico')->all())->pluck('tblhosting.id')->all();
    }

    /** Pedidos ativos na ResellerClub sem vínculo, com os destinos possíveis no WHMCS. */
    public function semVinculo(): array
    {
        $vinculados = Capsule::table(self::TABELA)->whereNotNull('pedido')->pluck('pedido')->map(fn($x) => (int) $x)->all();
        $emails = (new Clientes($this->api))->mapa();
        $clientes = Clientes::vinculos();
        $r = [];
        $erros = [];
        foreach (Rc::FAMILIAS as $familia => [$rotulo]) {
            try {
                $pedidos = $this->api->buscar("$familia/search.json", ['status' => ['Active', 'Suspended']]);
            } catch (ApiException $e) {
                $erros[] = "$rotulo: " . $e->getMessage();
                continue;
            }
            foreach ($pedidos as $o) {
                $id = (int) $o['orders.orderid'];
                if (in_array($id, $vinculados, true)) {
                    continue;
                }
                $email = $emails[$o['entity.customerid']] ?? '';
                $cliente = $clientes[$o['entity.customerid']] ?? null;
                $dominio = strtolower($o['entity.description']);
                $r[$id] = ['pedido' => $id, 'familia' => $familia, 'rotulo' => $rotulo, 'dominio' => $dominio, 'email' => $email,
                    'customer' => (int) $o['entity.customerid'], 'cliente' => $cliente, 'expira' => $o['orders.endtime'] ?? null, 'status' => $o['entity.currentstatus'] ?? '',
                    'faturas' => [], 'contratacoes' => [], 'planos' => [], 'servicos' => $cliente ? self::soltos($familia, (int) $cliente, $dominio) : [],
                    'produtos' => Capsule::table('tblproducts')->where('servertype', 'seixastecrc')->where('configoption1', $familia)->pluck('name', 'id')->all()];
                if ($espera = self::contratacoes($r[$id])) {
                    $r[$id]['contratacoes'] = $espera;
                    $r[$id]['servicos'] = array_keys($espera);
                    $r[$id]['produtos'] = [];
                }
                foreach ($r[$id]['servicos'] as $s) {
                    $r[$id]['faturas'][$s] = self::cobrancas((int) $s);
                }
                foreach ([...array_map(fn($s) => "s:$s", $r[$id]['servicos']), ...array_map(fn($x) => "p:$x", array_keys($r[$id]['produtos']))] as $destino) {
                    $r[$id]['configuracoes'][$destino] = self::configuracao($destino);
                }
                foreach (array_keys($espera) as $s) {
                    $planos = [(string) Capsule::table(self::TABELA)->where('servico', $s)->value('plano'), $r[$id]['configuracoes']["s:$s"][1] ?? null];
                    if (!Rc::ehEmail($familia) && $planos[1] !== null && $planos[0] !== $planos[1]) {
                        $r[$id]['planos'] = array_values(array_unique([...$r[$id]['planos'], ...$planos]));
                    }
                }
            }
        }
        return ['pedidos' => $r, 'erros' => $erros];
    }

    /**
     * Serviço => operação de contratação sem confirmação que este pedido pode ser: enquanto existirem, o pedido só vai para um deles.
     * O dono não entra na comparação, nem a existência do serviço: os dois podem ter mudado depois da contratação.
     */
    private static function contratacoes(array $o): array
    {
        return Capsule::table(self::TABELA)->whereNull('pedido')->where('familia', $o['familia'])->get(['servico', 'operacao'])
            ->filter(function ($v) use ($o) {
                $op = json_decode((string) $v->operacao, true);
                return ($op['dominio'] ?? null) === $o['dominio'];
            })->mapWithKeys(fn($v) => [(int) $v->servico => json_decode($v->operacao, true)['id']])->all();
    }

    /** Produto, plano, contas incluídas e família do destino "s:serviço" ou "p:produto"; no serviço, também o ciclo. */
    private static function configuracao(string $destino): ?array
    {
        $id = (int) substr($destino, 2);
        $s = str_starts_with($destino, 's:') ? Capsule::table('tblhosting')->where('id', $id)->first(['packageid', 'billingcycle']) : null;
        $p = Capsule::table('tblproducts')->where('id', $s->packageid ?? $id)->first(['id', 'servertype', 'configoption1', 'configoption2', 'configoption3']);
        return $p && ($s || $destino[0] === 'p') ? [(int) $p->id, (string) $p->configoption2, (string) $p->configoption3, "$p->servertype:$p->configoption1", ...($s ? [(string) $s->billingcycle] : [])] : null;
    }

    /** A lista foi lida antes: o pedido precisa continuar com o mesmo dono, domínio, situação e vencimento na ResellerClub. */
    private function conferirPedido(array $o): void
    {
        $r = $this->remoto($o['familia'], (int) $o['pedido']);
        if (!$r || (int) $r['entity.customerid'] !== (int) $o['customer'] || strcasecmp($r['entity.description'] ?? '', $o['dominio']) !== 0 || ($r['entity.currentstatus'] ?? '') !== $o['status']
            || ($r['orders.endtime'] ?? null) != ($o['expira'] ?? null)) {
            throw new \RuntimeException("{$o['dominio']}: o pedido {$o['pedido']} mudou na ResellerClub. Confira a lista atual.");
        }
    }

    /** Um serviço existente só recebe o pedido se cliente, domínio, família, situação e cobrança combinam com ele. */
    private function conferirServico(array $o, int $id, ?int $contas, string $adicionais, bool $contratando): void
    {
        if (!Capsule::table('tblhosting')->where('id', $id)->exists()) {
            throw new \RuntimeException("{$o['dominio']}: o serviço #$id foi excluído do WHMCS. Confirme em Operações sem confirmação que a contratação aconteceu; o pedido volta à lista para outro destino.");
        }
        $local = Capsule::table('tblhosting as h')->join('tblproducts as p', 'p.id', '=', 'h.packageid')->where('h.id', $id)->where('h.userid', $o['cliente'])->where('h.domain', $o['dominio'])
            ->whereIn('h.domainstatus', ['Pending', 'Active', 'Suspended'])->where('p.servertype', 'seixastecrc')->where('p.configoption1', $o['familia'])->first(['h.domainstatus'])
            ?? throw new \RuntimeException("{$o['dominio']}: o serviço #$id mudou de cliente, domínio, produto ou situação. Se foi cancelado, confirme em Operações sem confirmação que a contratação aconteceu; o pedido volta à lista para outro destino. Para vincular, alinhe o cadastro no WHMCS ou o dono do pedido na ResellerClub.");
        if ($o['status'] === 'Suspended' && $local->domainstatus === 'Active') {
            throw new \RuntimeException("{$o['dominio']}: está suspenso na ResellerClub e ativo no WHMCS. Alinhe a situação antes.");
        }
        if ($o['status'] === 'Active' && $local->domainstatus === 'Suspended') {
            throw new \RuntimeException("{$o['dominio']}: está ativo na ResellerClub e suspenso no WHMCS. Suspenda no painel da ResellerClub ou reative no WHMCS antes.");
        }
        $this->conferirCobranca($o, $id, $contas, $adicionais, $contratando);
    }

    /** $aRenovar: quantas das cobranças do serviço, das mais novas, ainda não viraram renovação na ResellerClub. $destino: "s:ID" vincula a um serviço existente; "p:ID" cria o serviço sem fatura nem provisionamento. */
    public function vincular(array $o, string $destino, ?int $contas, string $pagamento, string $ciclo, ?string $adicionais = null, ?int $aRenovar = null, string $planoRemoto = ''): int
    {
        [$tipo, $id] = [substr($destino, 0, 2), (int) substr($destino, 2)];
        if (Rc::ehEmail($o['familia']) && !$contas) {
            throw new \RuntimeException("{$o['dominio']}: informe quantas contas o pedido tem hoje.");
        }
        if (str_starts_with($o['familia'], 'cloudsites/') && !isset(self::ADICIONAIS_ATUAIS[$adicionais ?? ''])) {
            throw new \RuntimeException("{$o['dominio']}: informe os adicionais de CPU e RAM que o pedido já tem.");
        }
        $adicionais = str_starts_with($o['familia'], 'cloudsites/') && $adicionais !== 'nenhum' ? $adicionais : '';
        if (!in_array($o['status'], ['Active', 'Suspended'], true)) {
            throw new \RuntimeException("{$o['dominio']}: situação \"{$o['status']}\" na ResellerClub não permite vínculo.");
        }
        $espera = self::contratacoes($o);
        if ($espera && ($tipo !== 's:' || !isset($espera[$id]))) {
            throw new \RuntimeException("{$o['dominio']}: há uma contratação sem confirmação no serviço #" . implode(', #', array_keys($espera)) . '. Vincule o pedido a ele.');
        }
        if ($tipo === 's:' && in_array($id, array_map('intval', $o['servicos']), true)) {
            if (Importacoes::reservado((int) $o['pedido'], $id)) {
                throw new \RuntimeException("{$o['dominio']}: há uma importação incompleta deste pedido ou do serviço #$id. Retome ou descarte antes.");
            }
            return Rc::exclusivo("servico:$id", function () use ($o, $id, $contas, $adicionais, $aRenovar, $espera, $planoRemoto) {
                $this->conferirPedido($o);
                $this->conferirServico($o, $id, $contas, $adicionais, (bool) $espera);
                $this->gravarVinculo($o, $id, $contas, $adicionais, $aRenovar, $planoRemoto);
                return $id;
            });
        }
        if ($tipo === 'p:' && isset($o['produtos'][$id]) && $o['cliente'] && isset(Rc::CICLOS[$ciclo])) {
            return $this->importar($o, $id, $contas, $pagamento, $ciclo, $adicionais);
        }
        throw new \RuntimeException("{$o['dominio']}: destino inválido.");
    }

    /** Cobranças do serviço, se forem as que o administrador viu e a quantidade informada couber nelas. */
    private static function classificadas(array $o, int $servico, ?int $aRenovar): array
    {
        $pagas = self::cobrancas($servico);
        if ($pagas && ($aRenovar === null || $aRenovar < 0 || $aRenovar > count($pagas))) {
            throw new \RuntimeException("{$o['dominio']}: o serviço #$servico tem " . count($pagas) . ' cobrança(s) a classificar: #' . implode(', #', $pagas) . '. Informe quantas das mais novas ainda não foram renovadas na ResellerClub (0 se nenhuma).');
        }
        if ($pagas !== ($o['faturas'][$servico] ?? [])) {
            throw new \RuntimeException("{$o['dominio']}: as cobranças do serviço #$servico mudaram. Confira a lista atual.");
        }
        foreach (array_slice($pagas, count($pagas) - (int) $aRenovar, null, true) as $item => $fatura) {
            if (self::mesesFaturados($servico, $item) === 0) {
                throw new \RuntimeException("{$o['dominio']}: a fatura #$fatura é proporcional e não renova pelo addon; deixada como a renovar, travaria as seguintes. Renove esse período pelo painel da ResellerClub e informe uma quantidade que não a inclua.");
            }
        }
        return $pagas;
    }

    /** Só insere, ou completa uma contratação sem confirmação do mesmo serviço. Nunca troca um vínculo existente. */
    private function gravarVinculo(array $o, int $servico, ?int $contas, string $adicionais, ?int $aRenovar = null, string $planoRemoto = '', string $ciclo = '', ?int $produto = null, ?int $ordem = null): void
    {
        $dados = ['pedido' => $o['pedido'], 'cliente' => $o['cliente'], 'familia' => $o['familia'], 'customer' => $o['customer'], 'contas' => Rc::ehEmail($o['familia']) ? $contas : null, 'adicionais' => $adicionais, 'operacao' => null];
        Capsule::connection()->transaction(function () use ($servico, $dados, $o, $aRenovar, $planoRemoto, $ciclo, $produto, $ordem, $contas, $adicionais) {
            $s = Capsule::table('tblhosting')->where('id', $servico)->lockForUpdate()->first(['userid', 'domain', 'billingcycle', 'domainstatus', 'packageid', 'orderid']);
            if (!$s || ($ordem && (int) $s->orderid !== $ordem) || ($produto && (int) $s->packageid !== $produto) || (int) $s->userid !== (int) $o['cliente'] || strcasecmp($s->domain, $o['dominio']) !== 0 || ($ciclo !== '' && [$s->billingcycle, $s->domainstatus] !== [$ciclo, $o['status']])) {
                throw new \RuntimeException("{$o['dominio']}: o cliente, o domínio, o produto, o pedido, o ciclo ou a situação do serviço #$servico mudou no WHMCS durante a gravação." . ($ciclo === '' ? '' : " O pedido foi importado como $ciclo e {$o['status']}."));
            }
            if ($ordem && ($st = Capsule::table('tblorders')->where('id', $ordem)->lockForUpdate()->value('status')) !== 'Active') {
                throw new \RuntimeException("{$o['dominio']}: o pedido #$ordem está \"$st\" no WHMCS e o serviço não será vinculado.");
            }
            $atual = Capsule::table(self::TABELA)->where('servico', $servico)->lockForUpdate()->first();
            // O administrador confirmou uma contratação específica, ou nenhuma: outra que tenha surgido pode ser de outro pedido.
            if ((!$atual || !$atual->pedido) && ($atual ? json_decode($atual->operacao, true)['id'] : null) !== ($o['contratacoes'][$servico] ?? null)) {
                throw new \RuntimeException("{$o['dominio']}: a contratação pendente do serviço #$servico não é a que estava na lista, ou não é deste pedido. Confira a lista atual.");
            }
            Capsule::table('tblproducts')->where('id', $s->packageid)->lockForUpdate()->first();
            // O plano remoto foi conferido com o produto que estava na lista. Na importação, o serviço nasceu do produto escolhido.
            $config = self::configuracao("s:$servico");
            if (!$config || !in_array($o['configuracoes']["s:$servico"] ?? $o['configuracoes']["p:$config[0]"] ?? null, [$config, array_slice($config, 0, 4)], true)) {
                throw new \RuntimeException("{$o['dominio']}: o produto, o plano, as contas incluídas ou o ciclo do serviço #$servico mudaram. Confira a lista atual.");
            }
            // Tudo o que foi conferido antes da trava, de novo: o cadastro pode ter sido editado na espera.
            $ciclo === '' ? $this->conferirServico($o, $servico, $contas, $adicionais, (bool) self::contratacoes($o)) : $this->conferirCobranca($o, $servico, $contas, $adicionais);
            $classificar = function () use ($servico, $o, $aRenovar, $config) {
                $pagas = self::classificadas($o, $servico, $aRenovar);
                $feitas = count($pagas) - (int) $aRenovar;
                self::consumirFaturas($servico, array_keys(array_slice($pagas, 0, $feitas, true)));
                foreach (array_keys(array_slice($pagas, $feitas, null, true)) as $item) {
                    if (self::mesesFaturados($servico, $item) === null) {
                        Capsule::table(self::FATURAS)->updateOrInsert(['item' => $item], ['servico' => $servico, 'meses' => self::mesesDoCiclo($config[4])]);
                    }
                }
            };
            if (!$atual) {
                Capsule::table(self::TABELA)->insert(['servico' => $servico, 'plano' => self::plano($o['familia'], $config[1]), 'conta' => $this->api->conta()] + $dados);
                $classificar();
                return;
            }
            // O dono gravado na reserva pode ser o anterior: serviço e pedido já foram conferidos como do mesmo cliente.
            $op = json_decode((string) $atual->operacao, true);
            if ($atual->pedido || ($op['dominio'] ?? null) !== $o['dominio'] || $atual->familia !== $o['familia']) {
                throw new \RuntimeException("O serviço #$servico já tem vínculo ou contratação pendente de outro pedido.");
            }
            $plano = self::plano($o['familia'], $config[1]);
            if (self::plano($o['familia'], $atual->plano) !== $plano) {
                // Só quem conferiu o painel sabe se o pedido ficou no plano contratado ou já foi trocado.
                if (!in_array($planoRemoto, [$atual->plano, $plano], true)) {
                    throw new \RuntimeException("{$o['dominio']}: a contratação enviou o plano {$atual->plano} e o produto do serviço está com o plano $plano. Informe qual deles o pedido tem hoje na ResellerClub.");
                }
                $plano = $planoRemoto;
            }
            $classificar();
            Capsule::table(self::TABELA)->where('servico', $servico)->where('operacao', $atual->operacao)->update(['plano' => $plano] + $dados);
            self::consumirFaturas($servico, $op['faturas']);
        });
    }

    /** Só as opções do produto atual: o WHMCS pode guardar no serviço as de um grupo que o produto já não usa. */
    private static function quantidade(int $servico, string $nome): int
    {
        $qtds = Capsule::table('tblhostingconfigoptions as v')->join('tblproductconfigoptions as c', 'c.id', '=', 'v.configid')
            ->join('tblhosting as h', 'h.id', '=', 'v.relid')->join('tblproductconfiglinks as l', fn($j) => $j->on('l.gid', '=', 'c.gid')->on('l.pid', '=', 'h.packageid'))
            ->where('v.relid', $servico)->where('c.optionname', 'like', "$nome|%")->pluck('v.qty', 'c.id');
        if (count($qtds) > 1) {
            throw new \RuntimeException("O produto do serviço #$servico tem mais de uma opção configurável \"$nome|...\". Deixe só uma.");
        }
        return (int) $qtds->first();
    }

    /** Quantidade cobrada no WHMCS pela opção configurável "nome|...". */
    private static function cobrado(int $servico, string $nome): int
    {
        $qtd = self::quantidade($servico, $nome);
        if ($qtd > 1 && isset(self::ADICIONAIS[$nome])) {
            throw new \RuntimeException("O serviço #$servico cobra $qtd unidades de $nome, e o addon só contrata uma. Use uma opção Sim/Não.");
        }
        return $qtd;
    }

    /** A cobrança no WHMCS precisa refletir o pedido; senão o próximo ajuste também compraria ou apagaria contas. */
    private function conferirCobranca(array $o, int $servico, ?int $contas, string $cpuRam, bool $contratando = false): void
    {
        self::unitario($servico);
        if (!Rc::ehEmail($o['familia'])) {
            foreach (self::ADICIONAIS as $nome => $adicional) {
                $tem = in_array($adicional, explode(',', $cpuRam), true);
                // Ao completar uma contratação, o adicional que falta é comprado quando o WHMCS repetir a criação.
                if ($tem !== self::cobrado($servico, $nome) > 0 && ($tem || !$contratando)) {
                    throw new \RuntimeException("{$o['dominio']}: " . ($tem ? "o pedido tem $nome adicional e o serviço #$servico não cobra por isso" : "o serviço #$servico cobra $nome adicional e o pedido não tem") . '. Ajuste a opção configurável antes de vincular.');
                }
            }
            return;
        }
        $incluidas = max(1, (int) Capsule::table('tblhosting')->join('tblproducts', 'tblproducts.id', '=', 'tblhosting.packageid')->where('tblhosting.id', $servico)->value('tblproducts.configoption3'));
        $adicionais = self::cobrado($servico, 'contas');
        if ($incluidas + $adicionais !== $contas) {
            throw new \RuntimeException("{$o['dominio']}: o WHMCS cobra " . ($incluidas + $adicionais) . " conta(s) no serviço #$servico e o pedido tem $contas. Ajuste as contas adicionais no serviço antes de vincular.");
        }
    }

    public function importar(array $o, int $produto, ?int $contas, string $pagamento, string $ciclo, string $cpuRam, ?int $aRenovar = null): int
    {
        $expira = Rc::data($o['expira']);
        $quer = array_map(fn($adicional) => (int) in_array($adicional, explode(',', $cpuRam), true), self::ADICIONAIS);
        if (Rc::ehEmail($o['familia'])) {
            $adicionais = $contas - max(1, (int) Capsule::table('tblproducts')->where('id', $produto)->value('configoption3'));
            if ($adicionais < 0) {
                throw new \RuntimeException("{$o['dominio']}: o produto inclui mais contas do que as $contas do pedido.");
            }
            $quer = ['contas' => $adicionais];
        }
        $opcoes = [];
        foreach ($quer as $nome => $qtd) {
            // 3 = Sim/Não, 4 = quantidade.
            $opcao = Capsule::table('tblproductconfiglinks as l')->join('tblproductconfigoptions as c', 'c.gid', '=', 'l.gid')->join('tblproductconfigoptionssub as s', 's.configid', '=', 'c.id')
                ->where('l.pid', $produto)->where('c.optionname', 'like', "$nome|%")->whereIn('c.optiontype', $nome === 'contas' ? [4] : [3])->first(['c.id as config', 's.id as sub']);
            if (!$opcao && !$qtd) {
                continue;
            }
            $opcao ?? throw new \RuntimeException("{$o['dominio']}: o produto não tem a opção configurável \"$nome|...\" para cobrar $qtd adicional(is) do pedido.");
            $opcoes[$opcao->config] = ['optionid' => $opcao->sub, 'qty' => $qtd];
        }
        $config = self::configuracao("p:$produto");
        if (!$config || $config !== ($o['configuracoes']["p:$produto"] ?? null)) {
            throw new \RuntimeException("{$o['dominio']}: a família, o plano ou as contas incluídas do produto #$produto mudaram. Confira a lista atual.");
        }
        $plano = $config[1];
        $unico = function (int $proprio = 0) use ($o) {
            if ($s = array_diff(self::soltos($o['familia'], (int) $o['cliente'], $o['dominio']), [$proprio])) {
                throw new WhmcsRecusa("{$o['dominio']}: o cliente já tem o serviço #" . implode(', #', $s) . ' sem vínculo, e os dois seriam cobrados. Vincule o pedido a ele ou cancele-o antes.');
            }
        };
        $validar = function (int $servico, int $ordem) use ($o, $produto, $plano, $ciclo, $aRenovar, $unico) {
            $this->conferirPedido($o);
            if (!Capsule::table('tblproducts')->where('id', $produto)->where('servertype', 'seixastecrc')->where('configoption1', $o['familia'])->where('configoption2', $plano)->exists()) {
                throw new \RuntimeException("O produto #$produto não é mais da família do pedido {$o['pedido']}.");
            }
            $local = Capsule::table('tblhosting')->where('id', $servico)->where('orderid', $ordem)->whereIn('domainstatus', ['Pending', 'Active', 'Suspended'])->first(['userid', 'packageid', 'domain', 'billingcycle']);
            if (!$local || (int) $local->userid !== (int) $o['cliente'] || (int) $local->packageid !== $produto || strcasecmp($local->domain, $o['dominio']) !== 0 || $local->billingcycle !== $ciclo) {
                throw new \RuntimeException("O serviço #$servico não corresponde mais ao cliente, ao produto, ao domínio, ao ciclo e à ordem da importação do pedido {$o['pedido']}, ou foi cancelado.");
            }
            $unico($servico);
            $v = Capsule::table(self::TABELA)->where('servico', $servico)->first();
            if ($v && (int) $v->pedido !== (int) $o['pedido']) {
                throw new \RuntimeException("O serviço #$servico já está vinculado a outro pedido.");
            }
            if (!$v) {
                self::classificadas($o, $servico, $aRenovar); // antes de aceitar o pedido e de alterar o serviço; a gravação confere de novo
            }
        };
        $livre = function () use ($o, $unico) {
            if (Capsule::table(self::TABELA)->where('pedido', $o['pedido'])->exists()) {
                throw new WhmcsRecusa("{$o['dominio']}: o pedido {$o['pedido']} já foi vinculado.");
            }
            $unico();
        };
        return Importacoes::executar("pedido:{$o['pedido']}", compact('o', 'produto', 'config', 'contas', 'pagamento', 'ciclo', 'cpuRam') + ['conta' => $this->api->conta()], fn() => $livre() ?? Rc::whmcs('AddOrder', [
            'clientid' => $o['cliente'], 'paymentmethod' => $pagamento, 'pid' => [$produto], 'domain' => [$o['dominio']],
            'billingcycle' => [Rc::COLUNAS[Rc::CICLOS[$ciclo]]], 'noinvoice' => true, 'noinvoiceemail' => true, 'noemail' => true,
        ]), 'serviceids', $validar, function (int $servico) use ($quer): array {
            $l = Capsule::table('tblhosting')->where('id', $servico)->first(['domainstatus', 'nextduedate']);
            $r = ['situação' => $l->domainstatus ?? '', 'vencimento' => $l->nextduedate ?? ''];
            foreach (array_keys($quer) as $nome) { // todas, mesmo as de quantidade zero: o administrador pode ter acrescentado
                $r["quantidade da opção $nome"] = self::quantidade($servico, $nome);
            }
            return $r;
        }, ['situação' => $o['status'], 'vencimento' => $expira] + array_combine(array_map(fn($nome) => "quantidade da opção $nome", array_keys($quer)), $quer),
        fn(int $servico, int $ordem, callable $gravar) => Rc::exclusivo("servico:$servico", function () use ($servico, $ordem, $gravar, $o, $contas, $expira, $opcoes, $cpuRam, $validar, $aRenovar, $ciclo, $produto) {
            $validar($servico, $ordem);
            $gravar(fn() => Rc::whmcs('UpdateClientProduct', ['serviceid' => $servico, 'status' => $o['status'], 'nextduedate' => $expira, 'autorecalc' => true]
                + ($opcoes ? ['configoptions' => base64_encode(serialize($opcoes))] : [])));
            $this->conferirCobranca($o, $servico, $contas, $cpuRam);
            if (!Capsule::table(self::TABELA)->where('servico', $servico)->exists()) {
                $this->gravarVinculo($o, $servico, $contas, $cpuRam, $aRenovar, ciclo: $ciclo, produto: $produto, ordem: $ordem);
            }
        }));
    }

    // ---- Manutenção dos vínculos ----

    public static function vinculos(): array
    {
        return Capsule::table(self::TABELA . ' as v')->leftJoin('tblhosting as h', 'h.id', '=', 'v.servico')->whereNotNull('v.pedido')
            ->get(['v.*', 'h.userid', 'h.domain'])->map(fn($v) => (array) $v + ['donoMudou' => (int) $v->userid !== (int) $v->cliente])->keyBy('servico')->all();
    }

    /** Aceita o novo dono só depois que o pedido também estiver na conta dele na ResellerClub. */
    public function reconciliarDono(array $v): void
    {
        Rc::exclusivo("servico:{$v['servico']}", fn() => $this->aceitarDono($v));
    }

    private function aceitarDono(array $v): void
    {
        $remoto = (int) ($this->remoto($v['familia'], (int) $v['pedido'])['entity.customerid'] ?? 0);
        if (!$v['userid'] || !$remoto || Clientes::vinculado((int) $v['userid']) !== $remoto) {
            throw new \RuntimeException("O pedido {$v['pedido']} ainda não pertence ao cliente #{$v['userid']} na ResellerClub.");
        }
        $feito = (int) Capsule::table('tblhosting')->where('id', $v['servico'])->value('userid') === (int) $v['userid']
            && Capsule::table(self::TABELA)->where('servico', $v['servico'])->where('pedido', $v['pedido'])->where('familia', $v['familia'])
                ->where('cliente', $v['cliente'])->where('customer', $v['customer'])->update(['cliente' => $v['userid'], 'customer' => $remoto]);
        if (!$feito) {
            throw new \RuntimeException('O vínculo mudou durante a consulta, ou já estava reconciliado. Confira a lista atual.');
        }
    }

    /** Remove só o registro local, se ele ainda for o que o administrador viu. */
    public static function desvincular(array $v): void
    {
        Rc::exclusivo("servico:{$v['servico']}", function () use ($v) {
            if ((self::vinculos()[$v['servico']] ?? null) !== $v || !Capsule::table(self::TABELA)->where('servico', $v['servico'])->whereNull('operacao')->delete()) {
                throw new \RuntimeException('Sem vínculo, com operação pendente, ou o vínculo mudou. Confira a lista atual.');
            }
        });
    }
}
