<?php
namespace SeixasTec\Rc;

use WHMCS\Database\Capsule;

class Dominios
{
    /** Movimentações enviadas e ainda não vistas na conta de destino: "Success" só diz que a ResellerClub aceitou processar. */
    public const MOVIMENTOS = 'mod_seixastecrc_movimentos';

    private Clientes $clientes;

    public function __construct(private Api $api)
    {
        $this->clientes = new Clientes($api);
    }

    private function naRc(array $filtro = []): array
    {
        $emails = $this->clientes->mapa();
        return array_map(fn($d) => [
            'dominio' => strtolower($d['entity.description']),
            'pedido' => (int) $d['orders.orderid'],
            'customer' => (int) $d['entity.customerid'],
            'email' => $emails[$d['entity.customerid']] ?? '',
            'criado' => $d['orders.creationtime'] ?? null,
            'expira' => $d['orders.endtime'] ?? null,
            'adicionado' => $d['orders.creationdt'] ?? null,
            'status' => $d['entity.currentstatus'] ?? '',
        ], $this->api->buscar('domains/search.json', $filtro));
    }

    /** Domínios ativos na ResellerClub que não estão no WHMCS. */
    public function faltantes(): array
    {
        $locais = array_map('strtolower', Capsule::table('tbldomains')->pluck('domain')->all());
        $clientes = Clientes::vinculos();
        $r = [];
        foreach ($this->naRc(['status' => ['Active', 'Suspended', 'Pending Verification', 'Failed Verification']]) as $d) {
            if (!in_array($d['dominio'], $locais, true)) {
                $r[$d['dominio']] = $d + ['cliente' => $clientes[$d['customer']] ?? null];
            }
        }
        return $r;
    }

    public function atual(string $dominio): ?array
    {
        // A pesquisa também traz pedidos antigos do mesmo domínio, talvez de outra conta.
        $r = array_values(array_filter($this->naRc(['domain-name' => $dominio]), fn($d) => $d['dominio'] === strtolower($dominio) && !in_array($d['status'], ['Deleted', 'Archived'], true)));
        if (count($r) > 1) {
            throw new ApiException("$dominio tem mais de um pedido na ResellerClub (" . implode(', ', array_column($r, 'pedido')) . '). Confira no painel qual vale.', 1);
        }
        return $r ? $r[0] + ['cliente' => Clientes::vinculos()[$r[0]['customer']] ?? null] : null;
    }

    /** Período de renovação que a ResellerClub aceita. Sem preço no WHMCS, o domínio entraria com renovação grátis. */
    private static function anos(string $dominio, int $cliente): int
    {
        $tld = substr($dominio, strpos($dominio, '.') + 1);
        $anos = Rc::anosPadrao($tld);
        return (float) (Rc::whmcs('GetTLDPricing', ['clientid' => $cliente])['pricing'][$tld]['renew'][$anos] ?? 0) > 0 ? $anos
            : throw new WhmcsRecusa("$dominio: cadastre no WHMCS o preço de renovação do .$tld por $anos ano(s) antes de importar.");
    }

    /** Cadastra no WHMCS sem fatura, sem e-mail e sem enviar comando ao registrador. */
    public function importar(array $d, string $pagamento): int
    {
        if (!$d['cliente']) {
            throw new \RuntimeException("{$d['dominio']}: importe ou confirme antes o cliente {$d['email']}.");
        }
        if ($d['status'] !== 'Active') {
            // O WHMCS não tem situação equivalente para domínio suspenso ou com verificação pendente.
            throw new \RuntimeException("{$d['dominio']}: está \"{$d['status']}\" na ResellerClub. Regularize antes de importar.");
        }
        $expira = Rc::data($d['expira']);
        $criado = Rc::data($d['criado']);
        $validar = function (int $id, int $ordem) use ($d) {
            $r = $this->atual($d['dominio']);
            foreach (['pedido', 'customer', 'cliente', 'status', 'expira'] as $campo) {
                if (!$r || $r[$campo] != $d[$campo]) {
                    throw new \RuntimeException("{$d['dominio']}: o domínio mudou na ResellerClub. Confira os dados atuais.");
                }
            }
            if (self::repetido($id, $d['dominio'])) {
                throw new \RuntimeException("{$d['dominio']}: há outro cadastro deste domínio em aberto no WHMCS, e os dois seriam cobrados. Cancele o repetido.");
            }
            $anos = self::anos($d['dominio'], (int) $d['cliente']); // na retomada, o preço pode ter saído do WHMCS
            if (!Capsule::table('tbldomains')->where('id', $id)->where('orderid', $ordem)->where('userid', $d['cliente'])->where('domain', $d['dominio'])->whereIn('status', ['Pending', 'Pending Registration', 'Active'])->exists()) {
                throw new \RuntimeException("O domínio #$id do WHMCS não corresponde mais ao cliente e ao pedido de origem, ou foi cancelado.");
            }
            if ((int) Capsule::table('tbldomains')->where('id', $id)->value('registrationperiod') !== $anos) {
                throw new \RuntimeException("O domínio #$id do WHMCS está com período diferente de $anos ano(s), o que foi conferido. Corrija o período na ficha do domínio e repita.");
            }
        };
        return Importacoes::executar("dominio:{$d['dominio']}", ['d' => $d, 'pagamento' => $pagamento, 'conta' => $this->api->conta()], fn() => Capsule::table('tbldomains')->where('domain', $d['dominio'])->exists()
            ? throw new WhmcsRecusa("{$d['dominio']}: já existe no WHMCS.") : Rc::whmcs('AddOrder', [
            'clientid' => $d['cliente'],
            'paymentmethod' => $pagamento,
            'domain' => [$d['dominio']],
            'domaintype' => ['register'],
            'regperiod' => [self::anos($d['dominio'], (int) $d['cliente'])],
            'noinvoice' => true,
            'noinvoiceemail' => true,
            'noemail' => true,
        ]), 'domainids', $validar, function (int $id): array {
            $l = Capsule::table('tbldomains')->where('id', $id)->first(['status', 'nextduedate', 'expirydate', 'registrationdate', 'registrar']);
            return ['situação' => $l->status ?? '', 'vencimento' => $l->nextduedate ?? '', 'expiração' => $l->expirydate ?? '', 'registro' => $l->registrationdate ?? '', 'registrador' => $l->registrar ?? ''];
        }, ['situação' => 'Active', 'vencimento' => $expira, 'expiração' => $expira, 'registro' => $criado, 'registrador' => Rc::REGISTRADOR],
        function (int $id, int $ordem, callable $gravar) use ($criado, $expira, $validar) {
            $validar($id, $ordem);
            $gravar(fn() => Rc::whmcs('UpdateClientDomain', [
                'domainid' => $id,
                'regdate' => $criado,
                'expirydate' => $expira,
                'nextduedate' => $expira,
                'registrar' => Rc::REGISTRADOR,
                'status' => 'Active',
                'autorecalc' => true,
            ]));
            $validar($id, $ordem); // cliente, domínio, pedido e período podem ter mudado durante a gravação
        });
    }

    /**
     * Domínios cujo dono no WHMCS é diferente do dono na ResellerClub.
     * products/move.json leva junto os outros produtos do mesmo domínio, por isso eles são listados.
     */
    public function donosDivergentes(): array
    {
        $locais = [];
        foreach (Capsule::table('tbldomains')->join('tblclients', 'tblclients.id', '=', 'tbldomains.userid')
            ->where('tbldomains.registrar', Rc::REGISTRADOR)->where('tbldomains.status', 'Active')
            ->get(['tbldomains.id', 'tbldomains.domain', 'tbldomains.userid', 'tblclients.email']) as $l) {
            $locais[strtolower($l->domain)] = $l;
        }
        $vinculos = Clientes::vinculos();
        $r = [];
        foreach ($this->naRc(['status' => ['Active']]) as $d) {
            $l = $locais[$d['dominio']] ?? null;
            if ($l && ($vinculos[$d['customer']] ?? null) !== (int) $l->userid) {
                $r[$d['dominio']] = $d + ['id' => (int) $l->id, 'cliente' => (int) $l->userid, 'emailWhmcs' => $l->email, 'produtos' => [], 'incompleto' => false];
            }
        }
        foreach ($r ? Rc::FAMILIAS : [] as $familia => [$rotulo]) {
            try {
                // Sem filtro de situação: um pedido inativo também acompanha o domínio.
                $pedidos = $this->api->buscar("$familia/search.json");
            } catch (ApiException) {
                foreach ($r as $dominio => $_) {
                    $r[$dominio]['produtos']["?$familia"] = "$rotulo (não foi possível consultar)";
                    $r[$dominio]['incompleto'] = true;
                }
                continue;
            }
            foreach ($pedidos as $o) {
                $dominio = strtolower($o['entity.description']);
                if (isset($r[$dominio]) && (int) $o['entity.customerid'] === $r[$dominio]['customer'] && !in_array($o['entity.currentstatus'] ?? '', ['Deleted', 'Archived'], true)) {
                    $r[$dominio]['produtos'][(int) $o['orders.orderid']] = $rotulo;
                }
            }
        }
        return $r;
    }

    public function mover(array $d, bool $confirmado): void
    {
        if (!$confirmado) {
            throw new \RuntimeException('Marque a confirmação: a mudança leva junto todos os produtos do domínio. ' . implode(', ', $d['produtos']));
        }
        if ($d['incompleto']) {
            throw new \RuntimeException('Não foi possível listar todos os produtos do domínio. Tente de novo ou mova pelo painel da ResellerClub.');
        }
        // A mesma trava da contratação: um serviço novo deste domínio iria junto na movimentação.
        Rc::exclusivo("dominio:{$d['dominio']}", fn() => $this->moverConferido($d));
    }

    private function moverConferido(array $d): void
    {
        $this->conferirLocal($d);
        $this->semMovimento($d['dominio']);
        $novo = $this->clientes->garantir((int) $d['cliente']);
        if (($this->donosDivergentes()[$d['dominio']] ?? null) != $d) {
            throw new \RuntimeException('O domínio ou os produtos dele mudaram na ResellerClub. Confira a lista atual.');
        }
        $this->conferirLocal($d); // as consultas à API demoram: o cadastro pode ter mudado
        Capsule::table(self::MOVIMENTOS)->insert(['dominio' => $d['dominio'], 'tentativa' => bin2hex(random_bytes(6)), 'pedido' => $d['pedido'], 'origem' => $d['customer'], 'destino' => $novo]);
        try {
            $this->api->executar('products/move.json', [
                'domain-name' => $d['dominio'],
                'existing-customer-id' => $d['customer'],
                'new-customer-id' => $novo,
                'default-contact' => 'oldcontact',
            ]);
        } catch (ApiException $e) {
            if ($e->getCode() !== 0) {
                Capsule::table(self::MOVIMENTOS)->where('dominio', $d['dominio'])->delete();
            }
            throw $e;
        }
    }

    public static function movimentos(): array
    {
        return Capsule::table(self::MOVIMENTOS)->orderBy('dominio')->get()->map(fn($m) => (array) $m)->keyBy('dominio')->all();
    }

    /** Recusa enquanto o domínio estiver a caminho de outra conta. O registro sai sozinho quando ele aparece no destino. */
    public function semMovimento(string $dominio): void
    {
        $m = self::movimentos()[$dominio] ?? null;
        if (!$m) {
            return;
        }
        $d = $this->atual($dominio);
        if (!$d || $d['pedido'] !== (int) $m['pedido'] || $d['customer'] !== (int) $m['destino']) {
            throw new \RuntimeException("$dominio está sendo movido da conta {$m['origem']} para a conta {$m['destino']} na ResellerClub. Espere terminar, ou confira em Addons > SeixasTec ResellerClub > Domínios. Nada foi enviado.");
        }
        self::liberarMovimento($m);
    }

    public static function liberarMovimento(array $m): void
    {
        Capsule::table(self::MOVIMENTOS)->where('dominio', $m['dominio'])->where('tentativa', $m['tentativa'])->delete();
    }

    /** Clientes do WHMCS com este domínio ativo, em qualquer registrador. O WHMCS não impede cadastro repetido. */
    public static function donos(string $dominio): array
    {
        return Capsule::table('tbldomains')->where('domain', $dominio)->where('status', 'Active')->distinct()->orderBy('userid')->pluck('userid')->map(fn($x) => (int) $x)->all();
    }

    private function conferirLocal(array $d): void
    {
        if (count($donos = self::donos($d['dominio'])) > 1) {
            throw new \RuntimeException("{$d['dominio']} está ativo no WHMCS em mais de um cliente (#" . implode(', #', $donos) . '). Deixe só o cadastro correto como ativo antes de mover.');
        }
        if (!Capsule::table('tbldomains')->where('id', $d['id'])->where('userid', $d['cliente'])->where('domain', $d['dominio'])->where('registrar', Rc::REGISTRADOR)->where('status', 'Active')->exists()) {
            throw new \RuntimeException('O domínio mudou de cliente, registrador ou situação no WHMCS. Confira a lista atual.');
        }
        if (Importacoes::emAberto($d['dominio'])) {
            throw new \RuntimeException('Há uma importação incompleta ou contratação sem confirmação deste domínio. Resolva na aba Serviços antes de mover.');
        }
        $servico = Capsule::table(Pedidos::TABELA . ' as v')->join('tblhosting as h', 'h.id', '=', 'v.servico')->where('h.userid', '!=', $d['cliente'])
            ->where(fn($q) => $q->whereIn('v.pedido', array_keys($d['produtos']))->orWhere(fn($q) => $q->where('h.domain', $d['dominio'])->where('v.customer', $d['customer'])))->value('v.servico');
        if ($servico) {
            throw new \RuntimeException("Transfira antes o serviço #$servico para o mesmo cliente no WHMCS.");
        }
    }

    /** Domínios com verificação de e-mail do titular (RAA/ICANN) pendente ou reprovada. */
    public function raa(): array
    {
        return $this->naRc(['status' => ['Pending Verification', 'Failed Verification']]);
    }

    public function reenviarRaa(int $pedido): void
    {
        $this->api->executar('domains/raa/resend-verification.xml', ['order-id' => $pedido]);
    }

    /** @param array $t linha de transferencias(); é relida, porque as outras linhas da lista também consultaram a API */
    public function reenviarAutorizacao(array $t): void
    {
        if ($this->transferencias($t['id'])->current() != $t || !$t['autorizavel'] || !self::aindaPendente($t)) {
            throw new \RuntimeException("{$t['dominio']}: a transferência mudou. Confira a lista atual.");
        }
        $this->api->executar('domains/resend-rfa.json', ['order-id' => $t['pedido']]);
    }

    /** Cada linha é consultada só quando é pedida: quem ativa a transferência usa o dado que acabou de ler. */
    public function transferencias(?int $id = null): \Generator
    {
        foreach (Capsule::table('tbldomains')->where('registrar', Rc::REGISTRADOR)->where('status', 'Pending Transfer')->when($id, fn($q) => $q->where('id', $id))->get(['id', 'domain', 'userid', 'orderid']) as $l) {
            $linha = ['id' => $l->id, 'dominio' => $l->domain, 'cliente' => $l->userid, 'ordem' => $l->orderid, 'pedido' => 0, 'status' => '', 'expira' => null, 'acao' => '', 'pronta' => false, 'autorizavel' => false];
            try {
                $d = $this->atual($l->domain) ?? throw new ApiException('Domínio não encontrado na ResellerClub.', 1);
                $linha = ['pedido' => $d['pedido'], 'status' => $d['status'], 'expira' => $d['expira']] + $linha;
                // O domínio pode já existir na revenda, em nome de outro cliente ou de um pedido anterior.
                $solicitada = strtotime((string) Capsule::table('tblorders')->where('id', $l->orderid)->value('date'));
                $problema = match (true) {
                    self::repetido((int) $l->id, $l->domain) => 'há outro cadastro deste domínio em aberto no WHMCS; cancele o repetido',
                    Clientes::vinculado((int) $l->userid) === null => 'cliente do WHMCS sem vínculo confirmado',
                    Clientes::vinculado((int) $l->userid) !== $d['customer'] => 'pertence a outro cliente na ResellerClub',
                    !is_numeric($d['adicionado']) || !$solicitada || (int) $d['adicionado'] <= $solicitada => 'pedido na ResellerClub não é posterior a esta transferência',
                    default => '',
                };
                $acoes = $this->api->buscar('actions/search-current.json', ['order-id' => [$linha['pedido']]]);
                // Com problema, o pedido pode ser de outro cliente; ativo e sem ação em andamento, não há o que autorizar.
                $linha['autorizavel'] = $problema === '' && ($acoes || $d['status'] !== 'Active');
                $linha['pronta'] = $problema === '' && !$acoes && $d['status'] === 'Active' && $d['expira'];
                foreach ($acoes as $a) {
                    $linha['acao'] = $a['actionstatusdesc'] ?? '';
                }
                $linha['acao'] = trim("$problema. {$linha['acao']}", '. ');
            } catch (ApiException $e) {
                $linha['acao'] = $e->getMessage();
            }
            yield $linha;
        }
    }

    /** Dois cadastros do mesmo domínio seriam ativados pelo mesmo pedido, e o cliente pagaria duas vezes por ano. */
    private static function repetido(int $id, string $dominio): bool
    {
        return Capsule::table('tbldomains')->where('domain', $dominio)->where('id', '!=', $id)->whereNotIn('status', ['Cancelled', 'Fraud', 'Expired', 'Transferred Away'])->exists();
    }

    /** O cadastro pode ter mudado durante a consulta à API. */
    private static function aindaPendente(array $t): bool
    {
        return !self::repetido((int) $t['id'], $t['dominio']) && Capsule::table('tbldomains')->where('id', $t['id'])->where('domain', $t['dominio'])->where('userid', $t['cliente'])->where('orderid', $t['ordem'])
            ->where('registrar', Rc::REGISTRADOR)->where('status', 'Pending Transfer')->exists();
    }

    /** Ativa no WHMCS as transferências já concluídas. */
    public function concluirTransferencias(): array
    {
        $feitas = [];
        foreach ($this->transferencias() as $t) {
            if ($t['pronta'] && self::aindaPendente($t)) {
                $expira = Rc::data($t['expira']);
                Rc::whmcs('UpdateClientDomain', ['domainid' => $t['id'], 'status' => 'Active', 'expirydate' => $expira, 'nextduedate' => $expira]);
                $feitas[] = $t['dominio'];
            }
        }
        return $feitas;
    }

    public function recalcularRecorrentes(): string
    {
        return Rc::recalcular(fn() => Capsule::table('tbldomains')->where('registrar', Rc::REGISTRADOR)->where('status', 'Active'), 'id',
            fn($id) => Rc::whmcs('UpdateClientDomain', ['domainid' => $id, 'autorecalc' => true]));
    }
}
