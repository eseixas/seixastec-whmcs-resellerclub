<?php
namespace SeixasTec\Rc;

use WHMCS\Database\Capsule;

/**
 * Correspondência entre o cliente do WHMCS e o da ResellerClub, por ID.
 * E-mail igual só sugere o par: qualquer pessoa pode se cadastrar no WHMCS com o e-mail de outra,
 * então ligar a uma conta que já existe exige confirmação do administrador.
 */
class Clientes
{
    public const TABELA = 'mod_seixastecrc_clientes';
    /** Suprime o cadastro automático enquanto importar() cria o cliente no WHMCS. */
    public static bool $importando = false;

    public function __construct(private Api $api)
    {
    }

    public static function email(int $clienteId): string
    {
        $email = Capsule::table('tblclients')->where('id', $clienteId)->value('email');
        return $email ?: throw new \RuntimeException("Cliente #$clienteId não encontrado no WHMCS.");
    }

    public function encontrar(string $email): ?int
    {
        foreach ($this->api->buscar('customers/search.json', ['username' => $email]) as $c) {
            if (strcasecmp($c['customer.username'] ?? '', $email) === 0) {
                return (int) $c['customer.customerid'];
            }
        }
        return null;
    }

    public static function vinculado(int $clienteId): ?int
    {
        $id = Capsule::table(self::TABELA)->where('cliente', $clienteId)->value('customer');
        return $id ? (int) $id : null;
    }

    /** ID na ResellerClub => ID no WHMCS. */
    public static function vinculos(): array
    {
        return Capsule::table(self::TABELA)->pluck('cliente', 'customer')->map(fn($x) => (int) $x)->all();
    }

    /** Confirmação do administrador para um par com o mesmo e-mail. $visto: a linha de comparar()['confirmar'] que ele conferiu. */
    public function vincular(array $visto): int
    {
        $conferido = (int) $visto['conta'];
        unset($visto['conta']);
        $clienteId = (int) $visto['id'];
        $id = $this->encontrar($visto['email']) ?? throw new \RuntimeException('Não há conta com esse e-mail na ResellerClub.');
        if ($id !== $conferido) {
            throw new \RuntimeException("O e-mail do cliente #$clienteId agora corresponde à conta $id, e não à conta $conferido que você conferiu.");
        }
        Capsule::connection()->transaction(function () use ($visto, $clienteId, $id) {
            if ((array) Capsule::table('tblclients')->where('id', $clienteId)->lockForUpdate()->first(array_keys($visto)) != $visto) {
                throw new \RuntimeException("O cadastro do cliente #$clienteId mudou no WHMCS. Confira a lista atual.");
            }
            if (isset(self::vinculos()[$id]) || self::vinculado($clienteId)) {
                throw new \RuntimeException("A conta $id ou o cliente #$clienteId já tem vínculo.");
            }
            Capsule::table(self::TABELA)->insert(['cliente' => $clienteId, 'customer' => $id, 'conta' => $this->api->conta()]);
        });
        return $id;
    }

    /**
     * Devolve o ID na ResellerClub, criando a conta se ela não existir.
     * $visto: a linha que o administrador conferiu, quando a criação parte da lista.
     */
    public function garantir(int $clienteId, ?array $visto = null): int
    {
        return self::vinculado($clienteId) ?? Rc::exclusivo("cliente:$clienteId", fn() => $this->cadastrar($clienteId, $visto));
    }

    private function cadastrar(int $clienteId, ?array $visto): int
    {
        if ($id = self::vinculado($clienteId)) {
            return $id;
        }
        $dados = self::dados($clienteId);
        if ($visto && (array) Capsule::table('tblclients')->where('id', $clienteId)->first(array_keys($visto)) != $visto) {
            throw new \RuntimeException("O cadastro do cliente #$clienteId mudou no WHMCS. Confira a lista atual.");
        }
        if ($id = $this->encontrar($dados['username'])) {
            throw new \RuntimeException("Já existe a conta $id com o e-mail do cliente #$clienteId na ResellerClub. Confirme o vínculo em Addons > SeixasTec ResellerClub > Clientes.");
        }
        $mudou = fn() => self::dados($clienteId) != $dados;
        if ($mudou()) {
            throw new \RuntimeException("O cadastro do cliente #$clienteId mudou no WHMCS durante a consulta. Nada foi enviado; repita a operação.");
        }
        $r = $this->api->post('customers/v2/signup.xml', $dados + ['passwd' => self::senhaAleatoria()]);
        $id = Rc::id($r) ?? throw new ApiException('Cadastro de cliente sem ID na resposta.', 0);
        Capsule::connection()->transaction(function () use ($clienteId, $id, $dados, $mudou) {
            Capsule::table('tblclients')->where('id', $clienteId)->lockForUpdate()->first();
            if ($mudou()) {
                throw new \RuntimeException("A conta $id foi criada na ResellerClub com {$dados['username']}, mas o cadastro do cliente #$clienteId mudou no WHMCS enquanto isso, e o vínculo não foi gravado. Deixe os dois com o mesmo e-mail e confirme o par em Addons > SeixasTec ResellerClub > Clientes.");
            }
            Capsule::table(self::TABELA)->insert(['cliente' => $clienteId, 'customer' => $id, 'conta' => $this->api->conta()]);
        });
        return $id;
    }

    public function atualizar(int $clienteId): void
    {
        // Duas edições seguidas: quem envia por último precisa ter lido por último.
        Rc::exclusivo("cliente:$clienteId", function () use ($clienteId) {
            if ($id = self::vinculado($clienteId)) {
                $this->api->executar('customers/modify.json', ['customer-id' => $id] + self::dados($clienteId));
            }
        });
    }

    public function excluir(int $clienteId): void
    {
        if ($id = self::vinculado($clienteId)) {
            self::anotarExclusao($clienteId, null); // o cron não repete um envio sem confirmação
            $this->api->executar('customers/delete.json', ['customer-id' => $id]);
            self::esquecer($clienteId);
        }
    }

    /** Vínculos de clientes que não existem mais no WHMCS: a exclusão na ResellerClub falhou ou não foi confirmada. */
    public static function orfaos(): array
    {
        return Capsule::table(self::TABELA . ' as v')->leftJoin('tblclients as c', 'c.id', '=', 'v.cliente')->whereNull('c.id')->get(['v.cliente', 'v.customer', 'v.excluir'])
            ->map(fn($v) => (array) $v)->keyBy('cliente')->all();
    }

    /** Só anota: neste momento a exclusão no WHMCS ainda pode falhar. null: a decisão é do administrador. */
    public static function anotarExclusao(int $clienteId, ?bool $naRc): void
    {
        Capsule::table(self::TABELA)->where('cliente', $clienteId)->update(['excluir' => $naRc]);
    }

    /** Quem desliga a opção espera que nada mais seja excluído, mesmo que ela seja religada antes do cron. O vínculo fica para decisão na aba Clientes. */
    public static function revogarExclusoes(): void
    {
        if ($n = Capsule::table(self::TABELA)->where('excluir', 1)->update(['excluir' => null])) {
            logActivity("SeixasTec ResellerClub: configuração salva com $n exclusão(ões) de cliente pendente(s). Decida em Addons > SeixasTec ResellerClub > Clientes.");
        }
    }

    /** Conclui o que foi anotado, só para clientes que de fato saíram do WHMCS. */
    public function concluirExclusoes(): string
    {
        $r = [];
        foreach (self::orfaos() as $id => $v) {
            if ($v['excluir'] === null) {
                continue; // não passou pelo gancho: fica para decisão na aba Clientes
            }
            if ($v['excluir'] && !Rc::ligado('excluir_clientes')) {
                Capsule::table(self::TABELA)->where('cliente', $id)->update(['excluir' => null]); // religar a opção não retoma esta exclusão
                $r[] = "#$id mantido (conta {$v['customer']}): Excluir clientes foi desligado depois da anotação. Decida em Addons > SeixasTec ResellerClub > Clientes";
                continue;
            }
            // Cada anotação vale uma tentativa: é consumida só se continuar de pé, porque a exclusão anterior pode ter demorado.
            if ($v['excluir'] && !Capsule::table(self::TABELA)->where('cliente', $id)->where('customer', $v['customer'])->where('excluir', 1)
                ->whereNotIn('cliente', Capsule::table('tblclients')->where('id', $id)->select('id'))->update(['excluir' => null])) {
                $r[] = "#$id mantido: a exclusão foi revogada ou o vínculo mudou durante a rotina";
                continue;
            }
            try {
                $v['excluir'] ? $this->excluir($id) : self::esquecer($id);
                $r[] = "#$id " . ($v['excluir'] ? "excluído (conta {$v['customer']})" : 'só o vínculo local removido');
            } catch (\RuntimeException $e) {
                $r[] = "#$id falhou e não será repetido: confira o painel e decida em Addons > SeixasTec ResellerClub > Clientes. " . $e->getMessage();
            }
        }
        return implode(', ', $r);
    }

    public static function esquecer(int $clienteId): void
    {
        Capsule::table(self::TABELA)->where('cliente', $clienteId)->delete();
    }

    public static function dados(int $clienteId): array
    {
        $r = Rc::whmcs('GetClientsDetails', ['clientid' => $clienteId, 'stats' => false]);
        // O WHMCS devolve valores com entidades HTML.
        $c = array_map(fn($v) => is_string($v) ? html_entity_decode($v, ENT_QUOTES) : $v, $r['client'] ?? $r);
        if (!preg_match('/^\+(\d{1,3})\.(.+)$/', $c['phonenumberformatted'] ?? '', $tel)) {
            throw new \RuntimeException("Cliente #$clienteId: telefone sem código do país.");
        }
        $nome = trim($c['firstname'] . ' ' . $c['lastname']);
        $estado = trim($c['state'] ?? '');
        return [
            'username' => $c['email'],
            'name' => $nome,
            'company' => trim($c['companyname'] ?? '') ?: $nome,
            'address-line-1' => $c['address1'],
            'address-line-2' => ($c['address2'] ?? '') ?: null,
            'city' => $c['city'],
            'state' => $estado ?: 'Not Applicable',
            'other-state' => $estado ? null : $c['city'],
            'country' => $c['countrycode'] ?? $c['country'],
            'zipcode' => $c['postcode'],
            'phone-cc' => $tel[1],
            'phone' => preg_replace('/\D/', '', $tel[2]),
            'lang-pref' => 'en',
        ];
    }

    /** 15 caracteres com maiúscula, minúscula, número e símbolo. */
    public static function senhaAleatoria(): string
    {
        $grupos = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnpqrstuvwxyz', '23456789', '!@#%+'];
        $s = '';
        for ($i = 0; $i < 15; $i++) {
            $g = $grupos[$i % 4];
            $s .= $g[random_int(0, strlen($g) - 1)];
        }
        return $s;
    }

    /** ID na ResellerClub => e-mail. */
    public function mapa(): array
    {
        return array_column($this->api->buscar('customers/search.json'), 'customer.username', 'customer.customerid');
    }

    /** Listas indexadas pelo ID da conta, pelo ID do cliente e pelo par "cliente-conta". */
    public function comparar(): array
    {
        $rc = $this->api->buscar('customers/search.json');
        $locais = Capsule::table('tblclients')->where('status', '!=', 'Closed')->get(['id', 'firstname', 'lastname', 'email']);
        $emailsRc = array_map('strtolower', array_column($rc, 'customer.username'));
        $emailsLocais = array_map('strtolower', Capsule::table('tblclients')->pluck('email')->all());
        $vinculos = self::vinculos();
        $idPorEmail = array_combine($emailsRc, array_column($rc, 'customer.customerid'));
        $livres = $locais->filter(fn($c) => !in_array((int) $c->id, $vinculos, true));
        return [
            'importar' => array_column(array_filter($rc, fn($c) => !isset($vinculos[$c['customer.customerid']]) && !in_array(strtolower($c['customer.username']), $emailsLocais, true)), null, 'customer.customerid'),
            'confirmar' => $livres->filter(fn($c) => isset($idPorEmail[strtolower($c->email)]) && !isset($vinculos[$idPorEmail[strtolower($c->email)]]))
                ->map(fn($c) => (array) $c + ['conta' => (int) $idPorEmail[strtolower($c->email)]])->keyBy(fn($c) => "{$c['id']}-{$c['conta']}")->all(),
            'exportar' => $livres->filter(fn($c) => !in_array(strtolower($c->email), $emailsRc, true))->map(fn($c) => (array) $c)->keyBy('id')->all(),
        ];
    }

    /** $visto: a linha da lista que o administrador conferiu. */
    public function importar(array $visto): int
    {
        $customerId = (int) $visto['customer.customerid'];
        if (isset(self::vinculos()[$customerId])) {
            throw new \RuntimeException("A conta $customerId já está vinculada a um cliente do WHMCS.");
        }
        $c = $this->api->get('customers/details-by-id.json', ['customer-id' => $customerId]);
        foreach (['username', 'name', 'company'] as $campo) {
            if (isset($visto["customer.$campo"]) && trim((string) $visto["customer.$campo"]) !== trim((string) ($c[$campo] ?? ''))) {
                throw new \RuntimeException("O cadastro da conta $customerId mudou na ResellerClub. Confira a lista atual.");
            }
        }
        if (Capsule::table('tblclients')->where('email', $c['username'])->exists()) {
            throw new \RuntimeException("{$c['username']} já existe no WHMCS.");
        }
        [$nome, $sobrenome] = array_pad(preg_split('/\s+/', trim($c['name']), 2), 2, '-');
        self::$importando = true;
        try {
            $id = (int) Rc::whmcs('AddClient', [
                'firstname' => $nome,
                'lastname' => $sobrenome,
                'companyname' => $c['company'] ?? '',
                'email' => $c['username'],
                'address1' => $c['address1'] ?? '',
                'address2' => $c['address2'] ?? '',
                'city' => $c['city'] ?? '',
                'state' => $c['state'] ?? '',
                'postcode' => $c['zip'] ?? '',
                'country' => $c['country'] ?? '',
                'phonenumber' => '+' . ($c['telnocc'] ?? '') . '.' . ($c['telno'] ?? ''),
                'password2' => self::senhaAleatoria(),
                'noemail' => true,
                'skipvalidation' => true,
            ])['clientid'];
        } finally {
            self::$importando = false;
        }
        Capsule::table(self::TABELA)->insert(['cliente' => $id, 'customer' => $customerId, 'conta' => $this->api->conta()]);
        return $id;
    }
}
