<?php
if (!defined('WHMCS')) {
    die('Acesso direto negado.');
}

require_once __DIR__ . '/lib/bootstrap.php';

use SeixasTec\Rc\{Api, Clientes, Pedidos, Rc, Rotinas};
use WHMCS\Database\Capsule;

/** Uma falha na ResellerClub não pode impedir o cadastro no WHMCS. */
function seixastecrc_seguro(string $tarefa, callable $f): void
{
    try {
        $f();
    } catch (\Throwable $e) {
        logActivity("SeixasTec ResellerClub: $tarefa falhou. " . $e->getMessage());
    }
}

add_hook('ClientAdd', 1, function ($vars) {
    if (Rc::ligado('sinc_clientes') && !Clientes::$importando) {
        $id = (int) ($vars['client_id'] ?? $vars['userid']);
        seixastecrc_seguro("cadastro do cliente #$id", fn() => (new Clientes(Api::doWhmcs()))->garantir($id));
    }
});

add_hook('ClientEdit', 1, function ($vars) {
    if (!Rc::ligado('sinc_clientes')) {
        return;
    }
    $antes = (array) ($vars['olddata'] ?? []);
    $campos = ['firstname', 'lastname', 'companyname', 'email', 'address1', 'address2', 'city', 'state', 'postcode', 'country', 'phonenumber'];
    foreach ($campos as $c) {
        if (isset($vars[$c]) && (string) $vars[$c] !== (string) ($antes[$c] ?? '')) {
            $id = (int) $vars['userid'];
            seixastecrc_seguro("atualização do cliente #$id", fn() => (new Clientes(Api::doWhmcs()))->atualizar($id));
            return;
        }
    }
});

add_hook('PreDeleteClient', 1, function ($vars) {
    $id = (int) $vars['userid'];
    seixastecrc_seguro("anotação da exclusão do cliente #$id", fn() => Clientes::anotarExclusao($id, Rc::ligado('excluir_clientes')));
});

// O WHMCS não informa o que mudou nem se o valor novo já foi gravado: salvar a configuração revoga toda exclusão ainda não feita.
add_hook('AddonModuleConfigSave', 1, function () {
    seixastecrc_seguro('revogação das exclusões pendentes', fn() => Clientes::revogarExclusoes());
});

// InvoiceCreation roda antes do pagamento por saldo; InvoiceCreated cobre a fatura que nasceu como rascunho sem itens.
foreach (['InvoiceCreation', 'InvoiceCreated'] as $gancho) {
    add_hook($gancho, 1, function ($vars) {
        seixastecrc_seguro("registro do período da fatura #{$vars['invoiceid']}", fn() => Pedidos::registrarFatura((int) $vars['invoiceid']));
    });
}

add_hook('DailyCronJob', 1, function () {
    seixastecrc_seguro('rotina diária', fn() => Rotinas::diaria(Api::doWhmcs()));
});

// Em serviço de e-mail a senha é de cada caixa: o "Alterar senha" do menu do serviço falharia sempre.
add_hook('ClientAreaPrimarySidebar', 1, function ($menu) {
    seixastecrc_seguro('ajuste do menu do serviço', function () use ($menu) {
        $acoes = $menu->getChild('Service Details Actions');
        $servico = $acoes ? \Menu::context('service') : null;
        $familia = $servico ? Capsule::table('tblhosting')->join('tblproducts', 'tblproducts.id', '=', 'tblhosting.packageid')
            ->where('tblhosting.id', $servico->id)->where('tblproducts.servertype', 'seixastecrc')->value('tblproducts.configoption1') : null;
        if (Rc::ehEmail((string) $familia)) {
            $acoes->removeChild('Change Password');
        }
    });
});

add_hook('AdminHomeWidgets', 1, function () {
    return new class extends \WHMCS\Module\AbstractWidget {
        protected $title = 'ResellerClub';
        protected $description = 'Saldo na ResellerClub';
        protected $weight = 150;
        protected $columns = 1;
        protected $cache = true;
        protected $cacheExpiry = 3600;
        protected $requiredPermission = 'View Income Totals';

        public function getData()
        {
            try {
                return Rotinas::saldo(Api::doWhmcs());
            } catch (\Throwable $e) {
                return ['erro' => $e->getMessage()];
            }
        }

        public function generateOutput($data)
        {
            $texto = $data['erro'] ?? sprintf('Saldo: %s %.2f', $data['moeda'], $data['valor']);
            return '<div class="widget-content-padded">' . htmlspecialchars($texto, ENT_QUOTES) . '</div>';
        }
    };
});
