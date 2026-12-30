<?php
namespace SeixasTec\Rc;

use WHMCS\Database\Capsule;

/** Código 0 = sem resposta confiável: a operação pode ter sido executada na ResellerClub. */
class ApiException extends \RuntimeException
{
    /**
     * $diagnostico: o que pode ir para o log e a tela quando a mensagem traz texto recebido da ResellerClub.
     * $pedido: o entityid de uma resposta 2xx legível que não confirma nem recusa. Recusa, erro e resposta ilegível nunca o trazem.
     */
    public function __construct(string $mensagem = '', int $codigo = 0, ?\Throwable $anterior = null, private ?string $diagnostico = null, public readonly ?int $pedido = null)
    {
        parent::__construct($mensagem, $codigo, $anterior);
    }

    /** O erro sem nenhum texto da resposta: só código HTTP e nomes dos campos. */
    public function diagnostico(): string
    {
        return $this->diagnostico ?? $this->getMessage();
    }
}

/** Recusa das rotas de e-mail enquanto o SPF do domínio não está no DNS. */
class DominioNaoConfirmado extends ApiException
{
}

/** Cliente da HTTP API legada: https://manage.resellerclub.com/kb/answer/744 */
class Api
{
    private const REDEFINIR = 'mail/user/reset-password.json'; // a resposta traz a senha nova
    private $transporte;

    /** @param callable|null $transporte fn(string $metodo, string $url, string $corpo): [int $http, string $resposta] */
    public function __construct(private string $usuario, private string $chave, private bool $teste = false, ?callable $transporte = null)
    {
        if ($usuario === '' || $chave === '') {
            throw new ApiException('Credenciais ausentes: preencha Reseller ID e API Key no registrador ResellerClub do WHMCS.', 1);
        }
        $this->transporte = $transporte ?? [self::class, 'curl'];
    }

    /** Usa as credenciais do registrador nativo, para a chave existir em um lugar só (e cifrada pelo WHMCS). */
    public static function doWhmcs(): self
    {
        if (!function_exists('getRegistrarConfigOptions')) {
            require_once ROOTDIR . '/includes/registrarfunctions.php';
        }
        $c = getRegistrarConfigOptions('resellerclub');
        $api = new self(trim((string) ($c['ResellerID'] ?? '')), trim((string) ($c['APIKey'] ?? '')), !empty($c['TestMode']));
        foreach ([Clientes::TABELA, Pedidos::TABELA] as $tabela) {
            $outra = Capsule::table($tabela)->where('conta', '!=', $api->conta())->value('conta');
            if ($outra !== null) {
                throw new ApiException("Os vínculos gravados são da revenda $outra e o registrador do WHMCS usa a {$api->conta()}. Nada é enviado até as duas coincidirem; veja \"Troca de revenda\" no README.", 1);
            }
        }
        return $api;
    }

    /** Revenda e ambiente a que os IDs de cliente e de pedido pertencem. Trocar só a chave não muda a conta. */
    public function conta(): string
    {
        return $this->usuario . ($this->teste ? ' (teste)' : '');
    }

    public function usuario(): string
    {
        return $this->usuario;
    }

    public function get(string $caminho, array $params = []): mixed
    {
        return $this->chamar('GET', $caminho, $params);
    }

    public function post(string $caminho, array $params = []): mixed
    {
        return $this->chamar('POST', $caminho, $params);
    }

    public const INCERTA = 'A ResellerClub não confirmou a conclusão. Confira no painel antes de repetir.';

    private int $http = 0;

    /** POST que só retorna com sucesso confirmado. Qualquer resposta que não seja sucesso nem recusa explícita é incerta. */
    public function executar(string $caminho, array $params = []): mixed
    {
        $r = $this->post($caminho, $params);
        if ($r === false || $r === 'false') {
            throw new ApiException('A ResellerClub recusou a operação.', 1);
        }
        $situacao = is_array($r) ? $r['actionstatus'] ?? $r['status'] ?? null : $r;
        if ($r === true || $r === 'true' || (is_array($r) && is_string($situacao) && strcasecmp($situacao, 'success') === 0)) {
            return $r;
        }
        // O texto da resposta pode repetir a senha ou a chave: fica só no log, onde os segredos são ocultados.
        $diagnostico = self::resumo($this->http, $r);
        throw new ApiException(self::INCERTA . " $diagnostico", 0, null, $diagnostico, Rc::id(is_array($r) ? $r['entityid'] ?? null : null));
    }

    private static function resumo(int $http, mixed $r): string
    {
        return "HTTP $http. Campos recebidos: " . self::campos($r) . '.';
    }

    /** Só os nomes dos campos de uma resposta, para diagnosticar um formato novo sem registrar valores. */
    public static function campos(mixed $r): string
    {
        $nomes = [];
        $percorrer = function (array $dados, string $pai) use (&$percorrer, &$nomes) {
            foreach ($dados as $nome => $valor) {
                $nome = is_int($nome) ? '[]' : (preg_match('/^((orders|entity|entitytype|customer)\.)?[A-Za-z][A-Za-z_-]{0,39}$/D', $nome) ? $nome : '?'); // nome fora do comum pode ser um valor
                $nomes["$pai$nome"] = true;
                is_array($valor) && $percorrer($valor, "$pai$nome.");
            }
        };
        is_array($r) && $percorrer($r, '');
        return implode(', ', array_slice(array_keys($nomes), 0, 30)) ?: 'nenhum (' . get_debug_type($r) . ')';
    }

    /** Percorre todas as páginas de um método search.json. Se a lista mudar no meio, um registro pode trocar de página e sumir: recusa. */
    public function buscar(string $caminho, array $params = []): array
    {
        $linhas = [];
        $antes = null;
        for ($pagina = 1; ; $pagina++) {
            $r = $this->get($caminho, $params + ['no-of-records' => 100, 'page-no' => $pagina]);
            $total = is_array($r) && (is_int($r['recsindb'] ?? null) || is_string($r['recsindb'] ?? null) && ctype_digit($r['recsindb'])) && $r['recsindb'] >= 0 ? (int) $r['recsindb']
                : throw new ApiException('Pesquisa sem o total de registros na resposta da ResellerClub.', 0);
            $novas = array_filter($r, 'is_array');
            foreach ($novas as $l) {
                self::conferirLinha($caminho, $l);
                $id = $l['eaqid'] ?? $l['orders.orderid'] ?? $l['customer.customerid'] ?? null;
                if (($antes ?? $total) !== $total || $id !== null && isset($linhas["#$id"])) {
                    throw new ApiException('A lista da ResellerClub mudou durante a consulta. Tente de novo.', 0);
                }
                $id === null ? $linhas[] = $l : $linhas["#$id"] = $l;
            }
            if (count($linhas) > $total) {
                throw new ApiException('A ResellerClub devolveu mais registros do que o total informado.', 0);
            }
            if (($antes ?? $total) === $total && count($linhas) === $total) {
                return array_values($linhas);
            }
            $antes = $total;
            if (!$novas) {
                throw new ApiException('A ResellerClub devolveu uma lista incompleta.', 0);
            }
        }
    }

    /** Linha sem identificação sumiria nos filtros de quem pesquisa, e "não encontrado" libera compra. */
    private static function conferirLinha(string $caminho, array $l): void
    {
        [$ids, $textos] = match (true) {
            $caminho === 'customers/search.json' => [['customer.customerid'], ['customer.username']],
            str_ends_with($caminho, '/search.json') => [['orders.orderid', 'entity.customerid'], ['entity.description', 'entity.currentstatus']],
            default => [[], []],
        };
        foreach ($ids as $campo) {
            Rc::id($l[$campo] ?? null) ?? throw new ApiException("A ResellerClub devolveu um registro sem $campo válido.", 0);
        }
        foreach ($textos as $campo) {
            if (!is_string($l[$campo] ?? null) || trim($l[$campo]) === '') {
                throw new ApiException("A ResellerClub devolveu um registro sem $campo.", 0);
            }
        }
    }

    private function chamar(string $metodo, string $caminho, array $params): mixed
    {
        $params = array_map(fn($v) => is_bool($v) ? ($v ? 'true' : 'false') : $v, array_filter($params, fn($v) => $v !== null));
        // A API espera listas como status=A&status=B, sem colchetes.
        $corpo = preg_replace('/%5B\d+%5D=/', '=', http_build_query(['auth-userid' => $this->usuario, 'api-key' => $this->chave] + $params));
        $url = 'https://' . ($this->teste ? 'test.' : '') . 'httpapi.com/api/' . $caminho;

        $segredos = [];
        $senhas = array_intersect_key($params, ['passwd' => 1, 'new-passwd' => 1, 'old-passwd' => 1]);
        foreach (array_filter([$this->chave, ...array_values($senhas)], 'strlen') as $s) {
            array_push($segredos, $s, rawurlencode($s), urlencode($s), htmlspecialchars($s, ENT_QUOTES), trim(json_encode($s), '"'));
        }
        $temSenha = $senhas || $caminho === self::REDEFINIR;
        $segredos = array_values(array_unique($segredos));
        $visiveis = array_replace($params, array_map(fn() => '***', $senhas));
        try {
            [$http, $bruto] = $metodo === 'GET'
                ? ($this->transporte)('GET', "$url?$corpo", '')
                : ($this->transporte)('POST', $url, $corpo);
        } catch (ApiException $e) {
            $erro = str_replace($segredos, '***', $e->getMessage());
            $this->registrar($caminho, $visiveis, $erro, $segredos);
            throw new ApiException($erro, 0, null, 'Falha de rede, sem resposta HTTP.');
        }
        $this->http = $http;
        $this->registrar($caminho, $visiveis, "HTTP $http\n" . ($temSenha || str_starts_with($caminho, 'customers/') || str_ends_with($caminho, '/details.json') ? '(resposta omitida: dados do cliente, token ou senha)' : $bruto), $segredos);
        try {
            return self::interpretar($http, $bruto, str_starts_with($caminho, 'mail/'));
        } catch (ApiException $e) {
            // Texto visto na API real. Só é comparado: em chamada com senha, a mensagem recebida não sai daqui.
            if ($e->getCode() !== 0 && str_starts_with($caminho, 'mail/') && stripos($e->getMessage(), 'verify domain ownership') !== false) {
                throw new DominioNaoConfirmado('A ResellerClub recusou porque o domínio ainda não foi confirmado: falta o registro SPF no DNS.', $e->getCode());
            }
            // A resposta pode repetir a senha com qualquer combinação de escapes: a mensagem dela não sai daqui.
            throw new ApiException($temSenha ? "A ResellerClub recusou ou não confirmou uma chamada com senha (HTTP $http). A mensagem foi omitida; confira os dados no painel."
                : str_replace($segredos, '***', $e->getMessage()), $e->getCode(), null, self::resumo($http, json_decode($bruto, true)));
        }
    }

    private function registrar(string $caminho, array $params, string $resposta, array $segredos): void
    {
        if (function_exists('logModuleCall')) {
            logModuleCall('seixastecrc', $caminho, $params, $resposta, null, $segredos);
        }
    }

    /** $mail: as rotas mail/... devolvem {"response":{"status":...}}. O resultado é o de dentro, se o de fora não disser o contrário. */
    public static function interpretar(int $http, string $bruto, bool $mail = false): mixed
    {
        $bruto = trim($bruto);
        $dados = json_decode($bruto, true);
        $legivel = $dados !== null;
        if (!$legivel && str_starts_with($bruto, '<')) {
            $anterior = libxml_use_internal_errors(true);
            $xml = simplexml_load_string($bruto, options: LIBXML_NONET);
            libxml_clear_errors();
            libxml_use_internal_errors($anterior);
            if ($xml !== false && !in_array(strtolower($xml->getName()), ['html', 'head', 'body'], true)) {
                $legivel = true;
                $dados = self::xml($xml);
            }
        }
        $interna = $mail && is_array($dados) && is_array($dados['response'] ?? null) ? $dados['response'] : null;
        foreach (array_filter([$dados, $interna], 'is_array') as $d) {
            $situacao = strtolower((string) (is_scalar($d['status'] ?? null) ? $d['status'] : ''));
            $acao = strtolower((string) (is_scalar($d['actionstatus'] ?? null) ? $d['actionstatus'] : ''));
            if ($situacao === 'error' || $acao === 'failed' || $interna !== null && in_array($situacao, ['failed', 'failure'], true)) {
                $msg = $d['message'] ?? $d['error'] ?? $d['actionstatusdesc'] ?? 'erro sem descrição';
                // 408 e 5xx: a operação pode ter sido executada mesmo com um erro legível. Uma recusa comum com HTTP 500 também vira pendência, de propósito.
                throw new ApiException('ResellerClub: ' . (is_scalar($msg) ? $msg : json_encode($msg)), $http >= 500 || $http === 408 ? 0 : ($http >= 400 ? $http : 1));
            }
        }
        if ($http < 200 || $http >= 300) {
            throw new ApiException("ResellerClub respondeu HTTP $http" . ($http === 403 ? ' (confira a chave e o IP liberado no painel)' : ''), $http >= 400 && $http < 500 && $http !== 408 ? $http : 0);
        }
        if ($interna !== null) {
            foreach (array_intersect_key($dados, ['status' => 1, 'actionstatus' => 1]) as $fora) {
                if (!is_string($fora) || strcasecmp($fora, 'success') !== 0) {
                    throw new ApiException('A ResellerClub devolveu uma resposta com situações diferentes.', 0);
                }
            }
            return $interna;
        }
        if ($legivel) {
            return $dados;
        }
        // Só tokens chegam como texto puro; o resto é resposta vazia ou truncada.
        return preg_match('~^[A-Za-z0-9+/=_.-]+$~', $bruto) && $bruto !== 'null' ? $bruto : throw new ApiException('Resposta ilegível da ResellerClub.', 0);
    }

    private static function xml(\SimpleXMLElement $x): mixed
    {
        if (!$x->count()) {
            return trim((string) $x);
        }
        $r = [];
        foreach ($x->entry as $par) {
            $filhos = iterator_to_array($par->children(), false);
            if (count($filhos) === 2) {
                $r[(string) $filhos[0]] = self::xml($filhos[1]);
            }
        }
        return $r;
    }

    private static function curl(string $metodo, string $url, string $corpo): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ]);
        if ($metodo === 'POST') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $corpo);
        }
        $r = curl_exec($ch);
        if ($r === false) {
            throw new ApiException('Falha de rede com a ResellerClub: ' . curl_error($ch), 0);
        }
        return [(int) curl_getinfo($ch, CURLINFO_HTTP_CODE), $r];
    }
}
