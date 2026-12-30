<?php
if (!defined('WHMCS')) {
    die('Acesso direto negado.');
}

require_once __DIR__ . '/../../addons/seixastecrc/lib/bootstrap.php';

use SeixasTec\Rc\{Api, Aviso, Contas, Pedidos, Rc};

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
    return ['Abrir painel de gerenciamento' => 'painel', 'Gerenciar contas de e-mail' => 'email'];
}

function seixastecrc_conferir_envio(array $params): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        throw new \RuntimeException('O pedido não veio do botão do serviço.');
    }
    check_token('WHMCS.default');
    Rc::exigirTitular((int) $params['userid']);
}

/** Ações nas contas de e-mail. Termina em redirecionamento, menos ao redefinir senha: a senha nova só existe na resposta deste envio. */
function seixastecrc_email(array $params)
{
    $servico = (int) $params['serviceid'];
    $cliente = (int) $params['userid'];
    $acao = 'gerenciar as contas';
    try {
        seixastecrc_conferir_envio($params);
        $form = Rc::formulario();
        $campo = fn(string $nome): string => is_string($form[$nome] ?? null) ? $form[$nome] : '';
        $operacao = $campo('operacao');
        $verbo = Contas::OPERACOES[$operacao] ?? 'executar ação desconhecida em';
        // Nas recusas, o que foi pedido, com "?" no lugar de caractere estranho; no sucesso, a conta que a ação devolveu.
        $acao = "$verbo " . preg_replace('/[^A-Za-z0-9@._+-]/', '?', substr(trim($campo(in_array($operacao, Contas::NOVAS, true) ? 'nome_conta' : 'email')), 0, 254));
        Contas::usarChave($servico, $campo('chave'));
        $r = Rc::exclusivo("servico:$servico", fn() => (new Contas(Api::doWhmcs()))->executar($params, $operacao, $form));
        logActivity('SeixasTec ResellerClub: ' . Rc::autor() . " conseguiu $verbo {$r['conta']} no serviço #$servico.", $cliente);
        if ($r['senha'] !== null) {
            Rc::semCache();
            return [
                'templatefile' => 'templates/senha',
                'breadcrumb' => ["clientarea.php?action=productdetails&id=$servico" => 'Contas de e-mail'],
                'vars' => ['servico' => $servico, 'conta' => $r['conta'], 'senha_nova' => $r['senha']],
            ];
        }
        $aviso = ['success', $r['texto']];
        if ($operacao === 'redefinir') {
            $aviso = ['warning', "A senha de {$r['conta']} foi redefinida, mas não conseguimos ler a senha nova. Fale com o suporte."];
            logActivity("SeixasTec ResellerClub: a resposta de reset-password não trouxe a senha em campo reconhecido (serviço #$servico). Campos recebidos: {$r['campos']}.", $cliente);
        }
    } catch (\Throwable $e) {
        $motivo = $e->getMessage() . ($e instanceof Aviso && $e->getPrevious() ? ' ' . $e->getPrevious()->getMessage() : '');
        logActivity('SeixasTec ResellerClub: ' . Rc::autor() . " não conseguiu $acao no serviço #$servico. $motivo", $cliente);
        $aviso = ['danger', $e instanceof Aviso ? $e->getMessage() : 'Não foi possível concluir a ação agora. Confira a lista e tente de novo em instantes ou fale com o suporte.'];
    }
    $_SESSION['seixastecrc_aviso'][$servico] = $aviso;
    Rc::redirecionar("clientarea.php?action=productdetails&id=$servico");
}

/** Não usa ServiceSingleSignOn: o WHMCS só o chama em serviço com servidor associado, e este módulo não usa servidor. */
function seixastecrc_painel(array $params)
{
    try {
        seixastecrc_conferir_envio($params);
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

/** Lista para o template. Falha aqui não afeta o vencimento nem os registros DNS. */
function seixastecrc_contas(array $params): array
{
    try {
        Rc::exigirTitular((int) $params['userid']);
    } catch (\Throwable) {
        return ['estado' => 'restrito'];
    }
    try {
        return (new Contas(Api::doWhmcs()))->listar($params) + ['estado' => 'ok', 'chave' => Contas::chave((int) $params['serviceid']), 'aviso_para' => (string) ($params['clientsdetails']['email'] ?? '')];
    } catch (\Throwable $e) {
        logActivity("SeixasTec ResellerClub: a lista de contas do serviço #{$params['serviceid']} falhou. " . $e->getMessage(), (int) $params['userid']);
        return ['estado' => 'falha'];
    }
}

function seixastecrc_ClientArea(array $params)
{
    $servico = (int) $params['serviceid'];
    $ehEmail = Rc::ehEmail((string) ($params['configoption1'] ?? ''));
    $vars = ['servico' => $servico, 'painel' => !$ehEmail, 'email' => null, 'aviso' => $_SESSION['seixastecrc_aviso'][$servico] ?? null, 'campo_token' => generate_token(), 'registros' => [], 'expira' => '', 'indisponivel' => false, 'ativo' => ($params['status'] ?? 'Active') === 'Active'];
    try {
        $p = new Pedidos(Api::doWhmcs());
        $d = $p->detalhes($params);
        $vars['expira'] = is_numeric($d['endtime'] ?? null) ? date('d/m/Y', (int) $d['endtime']) : '';
        $vars['registros'] = $p->dns($params);
    } catch (\Throwable) {
        $vars['indisponivel'] = true; // o detalhe do erro fica no Module Log
    }
    unset($_SESSION['seixastecrc_aviso'][$servico]);
    if ($ehEmail && $vars['ativo']) {
        $vars['email'] = seixastecrc_contas($params);
    }
    return ['templatefile' => 'templates/clientarea', 'vars' => $vars];
}
