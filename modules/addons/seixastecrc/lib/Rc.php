<?php
namespace SeixasTec\Rc;

use WHMCS\Database\Capsule;

/** O WHMCS respondeu com erro: a chamada não foi executada. */
class WhmcsRecusa extends \RuntimeException
{
}

/** Configuração do addon e acesso à API interna do WHMCS. */
class Rc
{
    public const REGISTRADOR = 'resellerclub';
    public const CICLOS = ['Monthly' => 1, 'Quarterly' => 3, 'Semi-Annually' => 6, 'Annually' => 12, 'Biennially' => 24, 'Triennially' => 36];
    public const COLUNAS = [1 => 'monthly', 3 => 'quarterly', 6 => 'semiannually', 12 => 'annually', 24 => 'biennially', 36 => 'triennially'];

    /** familia => [rótulo, chave de preço, tipo de produto WHMCS] */
    public const FAMILIAS = [
        'eelite/us' => ['Business Email (EUA)', 'eeliteus', 'other'],
        'enterpriseemail/us' => ['Enterprise Email (EUA)', 'enterpriseemailus', 'other'],
        'cloudsites/linux/us' => ['Cloud Hosting Linux (EUA)', 'cloudsiteslinuxus', 'hostingaccount'],
        'cloudsites/linux/in' => ['Cloud Hosting Linux (Índia)', 'cloudsiteslinuxin', 'hostingaccount'],
        'resellerhosting/linux/us' => ['Reseller Hosting Linux (EUA)', 'resellerhosting', 'reselleraccount'],
        'resellerhosting/linux/in' => ['Reseller Hosting Linux (Índia)', 'resellerhostinglinuxin', 'reselleraccount'],
    ];

    /** Período que o addon usa para o TLD. Os limites variam e a API não os informa: 1 ano serve a todos, menos ao .ai (base de conhecimento, resposta 746). */
    public static function anosPadrao(string $tld): int
    {
        return preg_match('/(^|\.)ai$/', $tld) ? 2 : 1;
    }

    public static function ehEmail(string $familia): bool
    {
        return str_starts_with($familia, 'eelite/') || str_starts_with($familia, 'enterpriseemail/');
    }

    public static function config(string $chave): string
    {
        return trim((string) Capsule::table('tbladdonmodules')->where('module', 'seixastecrc')->where('setting', $chave)->value('value'));
    }

    public static function ligado(string $chave): bool
    {
        return self::config($chave) === 'on';
    }

    /** O lote pode demorar: cada item é conferido de novo na sua vez, e o que saiu do módulo no meio fica como está. */
    public static function recalcular(callable $consulta, string $coluna, callable $recalcular): string
    {
        $feitos = 0;
        $fora = [];
        foreach ($consulta()->pluck($coluna) as $id) {
            if (!$consulta()->where($coluna, $id)->exists()) {
                $fora[] = "#$id";
                continue;
            }
            $recalcular($id);
            $feitos++;
        }
        return "$feitos recalculado(s)" . ($fora ? '; mudaram durante o lote e não foram alterados: ' . implode(', ', $fora) : '');
    }

    public static function whmcs(string $comando, array $dados = []): array
    {
        $r = localAPI($comando, $dados);
        if (($r['result'] ?? '') !== 'success') {
            throw new WhmcsRecusa("WHMCS $comando: " . ($r['message'] ?? 'erro desconhecido'));
        }
        return $r;
    }

    /** O painel abre a conta inteira na ResellerClub: só o titular do cliente entra. Convidado não, mesmo com a permissão productsso. */
    public static function exigirTitular(int $cliente): void
    {
        $usuario = (int) ((new \WHMCS\Authentication\CurrentUser())->user()?->id ?? throw new \RuntimeException('Nenhum usuário da área do cliente está logado.'));
        $r = self::whmcs('GetUserPermissions', ['user_id' => $usuario, 'client_id' => $cliente]);
        if (($r['is_owner'] ?? null) !== true || self::id($r['user_id'] ?? null) !== $usuario || self::id($r['client_id'] ?? null) !== $cliente) {
            throw new \RuntimeException("O WHMCS não confirmou o usuário #$usuario como titular do cliente #$cliente.");
        }
    }

    /** Quem está agindo na área do cliente, para o Activity Log. */
    public static function autor(): string
    {
        $atual = new \WHMCS\Authentication\CurrentUser();
        return 'usuário #' . ($atual->user()?->id ?? '?') . ($atual->isMasqueradingAdmin() ? " (administrador #{$atual->admin()?->id} como cliente)" : '');
    }

    /** Campos como o navegador enviou. O WHMCS pode converter & < > e aspas de $_POST, e isso mudaria uma senha. */
    public static function formulario(): array
    {
        parse_str((string) file_get_contents('php://input'), $campos);
        return $campos;
    }

    public static function semCache(): void
    {
        header('Cache-Control: no-store');
    }

    /** Encerra a requisição: o endereço pode ter um token e não deve passar pelo HTML do WHMCS. */
    public static function redirecionar(string $endereco): never
    {
        self::semCache();
        header("Location: $endereco", true, 303);
        exit;
    }

    /**
     * Uma execução por vez para o mesmo nome, em qualquer processo ou servidor que use este banco.
     * A trava é da conexão: se o PHP cair, o banco a libera.
     */
    public static function exclusivo(string $nome, callable $f, int $espera = 15): mixed
    {
        $db = Capsule::connection();
        $trava = 'seixastecrc:' . substr(hash('sha256', $db->getDatabaseName() . ":$nome"), 0, 32);
        if ((int) $db->selectOne('select get_lock(?, ?) as ok', [$trava, $espera], false)->ok !== 1) {
            throw new \RuntimeException('Outra operação da ResellerClub está em andamento. Tente de novo em instantes.');
        }
        try {
            return $f();
        } finally {
            $db->selectOne('select release_lock(?) as ok', [$trava], false);
        }
    }

    /** ID numérico de uma resposta. (int) sozinho aceitaria true como 1. */
    public static function id(mixed $v): ?int
    {
        return (is_int($v) || is_string($v) && ctype_digit($v)) && (int) $v > 0 ? (int) $v : null;
    }

    public static function data(mixed $timestamp): string
    {
        if (!is_numeric($timestamp) || $timestamp <= 0) {
            throw new \RuntimeException('Data inválida recebida da ResellerClub.');
        }
        return date('Y-m-d', (int) $timestamp);
    }
}
