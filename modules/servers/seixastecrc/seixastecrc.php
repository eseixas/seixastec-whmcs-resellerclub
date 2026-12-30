<?php
if (!defined('WHMCS')) {
    die('Acesso direto negado.');
}

require_once __DIR__ . '/../../addons/seixastecrc/lib/bootstrap.php';

use SeixasTec\Rc\{Api, Pedidos, Rc};

function seixastecrc_MetaData()
{
    return ['DisplayName' => 'SeixasTec ResellerClub', 'APIVersion' => '1.1', 'RequiresServer' => false];
}

function seixastecrc_ConfigOptions()
{
    return [
        'Produto' => ['Type' => 'dropdown', 'Options' => array_map(fn($f) => $f[0], Rc::FAMILIAS)],
        'ID do plano' => ['Type' => 'text', 'Size' => 10, 'Description' => 'Cloud e revenda. Deixe vazio em e-mail'],
        'Contas incluídas' => ['Type' => 'text', 'Size' => 5, 'Default' => '1', 'Description' => 'Só e-mail. Opção configurável "contas|..." soma contas adicionais'],
    ];
}

/** O WHMCS espera "success" ou o texto do erro. */
function seixastecrc_acao_servico(string $metodo, array $params): string
{
    try {
        Rc::exclusivo('servico:' . (int) $params['serviceid'], fn() => (new Pedidos(Api::doWhmcs()))->$metodo($params));
        return 'success';
    } catch (\Throwable $e) {
        logActivity("SeixasTec ResellerClub: $metodo no serviço #{$params['serviceid']} falhou. " . $e->getMessage());
        return $e->getMessage();
    }
}

function seixastecrc_CreateAccount(array $params)
{
    return seixastecrc_acao_servico('criar', $params);
}

function seixastecrc_Renew(array $params)
{
    return seixastecrc_acao_servico('renovar', $params);
}

function seixastecrc_SuspendAccount(array $params)
{
    return seixastecrc_acao_servico('suspender', $params);
}

function seixastecrc_UnsuspendAccount(array $params)
{
    return seixastecrc_acao_servico('reativar', $params);
}

function seixastecrc_TerminateAccount(array $params)
{
    return seixastecrc_acao_servico('encerrar', $params);
}

function seixastecrc_ChangePackage(array $params)
{
    return seixastecrc_acao_servico('alterar', $params);
}

function seixastecrc_ChangePassword(array $params)
{
    return seixastecrc_acao_servico('trocarSenha', $params);
}

/** O que o cliente pode chamar por modop=custom. O botão fica em templates/clientarea.tpl. */
function seixastecrc_ClientAreaAllowedFunctions()
{
    return ['Abrir painel de gerenciamento' => 'painel'];
}

/** Não usa ServiceSingleSignOn: o WHMCS só o chama em serviço com servidor associado, e este módulo não usa servidor. */
function seixastecrc_painel(array $params)
{
    try {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            throw new \RuntimeException('O pedido não veio do botão do serviço.');
        }
        check_token('WHMCS.default');
        Rc::exigirTitular((int) $params['userid']);
        $endereco = (new Pedidos(Api::doWhmcs()))->entrar($params, $_SERVER['REMOTE_ADDR']);
    } catch (\Throwable $e) {
        logActivity("SeixasTec ResellerClub: acesso ao painel do serviço #{$params['serviceid']} falhou. " . $e->getMessage());
        return 'Não foi possível abrir o painel agora. Tente de novo em instantes ou fale com o suporte.';
    }
    Rc::redirecionar($endereco);
}

function seixastecrc_AdminServicesTabFields(array $params)
{
    try {
        $d = (new Pedidos(Api::doWhmcs()))->detalhes($params);
        return [
            'Pedido na ResellerClub' => (int) $d['pedido'],
            'Situação na ResellerClub' => htmlspecialchars((string) ($d['currentstatus'] ?? '-'), ENT_QUOTES),
            'Expira na ResellerClub' => is_numeric($d['endtime'] ?? null) ? date('d/m/Y', (int) $d['endtime']) : '-',
        ];
    } catch (\Throwable $e) {
        return ['ResellerClub' => htmlspecialchars($e->getMessage(), ENT_QUOTES)];
    }
}

function seixastecrc_ClientArea(array $params)
{
    $vars = ['servico' => (int) $params['serviceid'], 'campo_token' => generate_token(), 'registros' => [], 'expira' => '', 'indisponivel' => false, 'ativo' => ($params['status'] ?? 'Active') === 'Active'];
    try {
        $p = new Pedidos(Api::doWhmcs());
        $d = $p->detalhes($params);
        $vars['expira'] = is_numeric($d['endtime'] ?? null) ? date('d/m/Y', (int) $d['endtime']) : '';
        $vars['registros'] = $p->dns($params);
    } catch (\Throwable) {
        $vars['indisponivel'] = true; // o detalhe do erro fica no Module Log
    }
    return ['templatefile' => 'templates/clientarea', 'vars' => $vars];
}
