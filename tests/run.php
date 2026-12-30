<?php
// Uso: composer install && php tests/run.php   (API da ResellerClub e do WHMCS simuladas; nada sai da máquina)
require __DIR__ . '/../vendor/autoload.php';

use Illuminate\Database\Capsule\Manager;
use SeixasTec\Rc\{Api, ApiException, Clientes, Contas, Dominios, Importacoes, Pedidos, Precos, Rc, Rotinas};

define('WHMCS', true);
class_alias(Manager::class, 'WHMCS\Database\Capsule');
eval('namespace WHMCS\Module; abstract class AbstractWidget {}');
eval('namespace WHMCS\Authentication; class CurrentUser { function user() { return $GLOBALS["usuario"]; } function admin() { return $GLOBALS["admin"] ?? null; } function isMasqueradingAdmin() { return isset($GLOBALS["admin"]); } }');
class Menu { static $servico = null; static function context($x) { return $x === 'service' ? self::$servico : null; } }
// Ganchos e módulo de servidor criam a própria Api: o cURL é trocado aqui para nada sair da máquina.
eval('namespace SeixasTec\Rc;
    function header($h, $r = true, $c = 0) { $GLOBALS["cabecalhos"][] = [$h, $c]; if (!empty($GLOBALS["pararNoRedirecionamento"]) && str_starts_with($h, "Location:")) throw new \\LogicException("redirecionou"); }
    function sleep($s) { $GLOBALS["esperas"][] = $s; if ($GLOBALS["aoEsperar"] ?? null) $GLOBALS["aoEsperar"](); return 0; }
    function file_get_contents($f, ...$a) { return $f === "php://input" ? $GLOBALS["corpo"] : \\file_get_contents($f, ...$a); }
    function curl_init($u) { return (object) ["u" => $u, "c" => null]; }
    function curl_setopt_array($h, $o) {}
    function curl_setopt($h, $o, $v) { $h->c = $v; }
    function curl_exec($h) { $h->r = ($GLOBALS["transporte"])($h->c === null ? "GET" : "POST", $h->u, (string) $h->c); return $h->r[1]; }
    function curl_getinfo($h, $o) { return $h->r[0]; }');
$db = new Manager();
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
$db->setAsGlobal();
$travas = [];
$pdo = $db->getConnection()->getPdo();
$pdo->sqliteCreateFunction('get_lock', function ($n, $t) use (&$travas, &$ocupada) { if ($ocupada) return 0; $travas[$n] = ($travas[$n] ?? 0) + 1; return 1; });
$pdo->sqliteCreateFunction('release_lock', function ($n) use (&$travas) { $travas[$n]--; return 1; });
foreach ([
    'tbladdonmodules' => 'module,setting,value', 'tblcurrencies' => 'id,code,rate', 'tblclients' => 'id,firstname,lastname,email,status',
    'tbldomains' => 'id,userid,domain,registrar,status,orderid,registrationperiod,nextduedate,expirydate,registrationdate', 'tbldomainpricing' => 'id,extension,autoreg', 'tblhosting' => 'id,userid,packageid,domain,billingcycle,domainstatus,orderid,nextduedate,qty default 1',
    'tblproducts' => 'id,name,servertype,configoption1,configoption2,configoption3,hidden,proratabilling default 0', 'tblproductgroups' => 'id,name',
    'tblproductconfiggroups' => 'id integer primary key,name,description', 'tblproductconfiglinks' => 'gid,pid',
    'tblproductconfigoptions' => 'id integer primary key,gid,optionname,optiontype,qtyminimum,qtymaximum,"order",hidden', 'tblproductconfigoptionssub' => 'id integer primary key,configid,optionname,sortorder,hidden',
    'tblpricing' => 'id integer primary key,type,currency,relid,msetupfee,qsetupfee,ssetupfee,asetupfee,bsetupfee,tsetupfee,monthly,quarterly,semiannually,annually,biennially,triennially',
    'tblinvoices' => 'id,status,userid default 1', 'tblinvoiceitems' => 'id integer primary key,invoiceid,type,relid', 'tblorders' => 'id,status,date', 'tblhostingconfigoptions' => 'relid,configid,optionid,qty',
    'tblemailtemplates' => 'id integer primary key,type,name,subject,message,attachments,fromname,fromemail,disabled,custom,language,copyto,blind_copy_to,plaintext',
] as $t => $c) {
    Manager::statement("create table $t ($c)");
}

$whmcs = $hooks = $log = [];
$falhaWhmcs = '';
$tldUsd = ['com' => ['register' => ['1' => '10.00', '2' => '20.00'], 'renew' => ['1' => '12.00'], 'transfer' => ['1' => '12.00']], 'net' => []];
function localAPI($c, $d) {
    global $whmcs, $falhaWhmcs, $aoChamar;
    $whmcs[] = [$c, $d];
    if ($aoChamar) $aoChamar($c, $d);
    if ($c === $falhaWhmcs) return ['result' => 'error', 'message' => "falha simulada em $c"];
    if ($c === 'GetUserPermissions') {
        // formato conferido no WHMCS 9.1.2; [usuário][cliente] => titular?
        $titular = [7 => [1 => true], 8 => [1 => false], 9 => [2 => true]][$d['user_id']][$d['client_id']] ?? null;
        return $titular === null ? ['result' => 'error', 'message' => 'User is not associated with client']
            : array_diff_key(array_replace(['result' => 'success', 'user_id' => $d['user_id'], 'client_id' => $d['client_id'], 'is_owner' => $titular, 'permissions' => ['profile', 'products', 'manageproducts', 'productsso']], $GLOBALS['trocarNaPermissao'] ?? []), array_flip($GLOBALS['semNaPermissao'] ?? []));
    }
    if ($c === 'AddOrder' && isset($d['domaintype'])) Manager::table('tbldomains')->insert(['id' => 77, 'orderid' => 9, 'userid' => $d['clientid'], 'domain' => $d['domain'][0], 'status' => 'Pending', 'registrationperiod' => $d['regperiod'][0]]);
    if ($c === 'AddOrder' && isset($d['pid'])) Manager::table('tblhosting')->insert(['id' => 88, 'orderid' => 9, 'userid' => $d['clientid'], 'packageid' => $d['pid'][0], 'domain' => $d['domain'][0], 'billingcycle' => 'Annually', 'domainstatus' => 'Pending']);
    if ($c === 'AddOrder' && $falhaWhmcs === 'depois') throw new RuntimeException('conexão perdida');
    if ($c === 'AddOrder') Manager::table('tblorders')->updateOrInsert(['id' => 9], ['status' => 'Pending']);
    if ($c === 'AcceptOrder') Manager::table('tblorders')->where('id', $d['orderid'])->update(['status' => 'Active']);
    if ($c === 'UpdateClientProduct' && isset($d['status'])) {
        Manager::table('tblhosting')->where('id', $d['serviceid'])->update(['domainstatus' => $d['status'], 'nextduedate' => $d['nextduedate'] ?? null]);
        foreach (unserialize(base64_decode($d['configoptions'] ?? '')) ?: [] as $cfg => $o) Manager::table('tblhostingconfigoptions')->updateOrInsert(['relid' => $d['serviceid'], 'configid' => $cfg], ['optionid' => $o['optionid'], 'qty' => $o['qty']]);
    }
    if ($c === 'UpdateClientDomain' && isset($d['registrar'])) Manager::table('tbldomains')->where('id', $d['domainid'])->update(['status' => $d['status'], 'registrar' => $d['registrar'], 'nextduedate' => $GLOBALS['vencimentoDoGancho'] ?? $d['nextduedate'], 'userid' => $GLOBALS['clienteDoGancho'] ?? Manager::table('tbldomains')->where('id', $d['domainid'])->value('userid'), 'expirydate' => $d['expirydate'], 'registrationdate' => $d['regdate']]);
    return ['result' => 'success'] + match ($c) {
        'GetClientsDetails' => ['client' => ['email' => Clientes::email($d['clientid']), 'firstname' => 'Ana', 'lastname' => 'Souza', 'companyname' => '', 'address1' => 'Rua A &amp; B', 'address2' => '', 'city' => 'Recife', 'state' => 'PE', 'postcode' => '50000', 'countrycode' => 'BR', 'phonenumberformatted' => '+55.8199999999']],
        'GetTLDPricing' => ['pricing' => !empty($GLOBALS['semPreco']) ? [] : (($d['currencyid'] ?? 1) == 2 ? $GLOBALS['tldUsd'] : ['com' => ['register' => ['1' => $GLOBALS['registroCom'] ?? '50.00', '2' => '100.00'], 'renew' => ['1' => '60.00'], 'transfer' => ['1' => '60.00']], 'ai' => ['renew' => ['3' => '90.00']], 'net' => ['register' => ['1' => '5.00'], 'renew' => ['1' => '70.00'], 'transfer' => []]])],
        'AddOrder' => ['orderid' => 9, 'domainids' => '77', 'productids' => '88'],
        'AddProduct' => ['pid' => 500],
        'AddClient' => ['clientid' => 3],
        'GetPaymentMethods' => ['paymentmethods' => ['paymentmethod' => [['module' => 'pix', 'displayname' => 'PIX']]]],
        'CreateOrUpdateTLD', 'UpdateClientDomain', 'UpdateClientProduct', 'AcceptOrder', 'SendAdminEmail' => [],
    };
}
function logActivity($m) { global $log; $log[] = $m; }
function logModuleCall(...$a) { global $log; $log[] = str_replace($a[5], '***', json_encode($a[2]) . $a[3]); }
function add_hook($n, $p, $f) { global $hooks; $hooks[$n] = $f; }
function generate_token() { return '<input type="hidden" name="token" value="t">'; }
function check_token($x) { if (($_POST['token'] ?? '') !== 't') throw new Exception('token inválido'); }
function getRegistrarConfigOptions($m) { return ['ResellerID' => '1', 'APIKey' => 'CHAVE', 'TestMode' => '']; }

$raiz = __DIR__ . '/../modules';
require "$raiz/addons/seixastecrc/seixastecrc.php";
require "$raiz/addons/seixastecrc/hooks.php";

$n = 0;
function ok($cond, $nome) { global $n; $n++; if (!$cond) { fwrite(STDERR, "FALHOU: $nome\n"); exit(1); } }
function falha(callable $f, string $trecho, string $nome) {
    try { $f(); } catch (\Throwable $e) { ok(str_contains($e->getMessage(), $trecho), "$nome ({$e->getMessage()})"); return $e; }
    ok(false, "$nome: não falhou");
}
function conf($k, $v) { Manager::table('tbladdonmodules')->updateOrInsert(['module' => 'seixastecrc', 'setting' => $k], ['value' => $v]); }

// API simulada: caminho => resposta ou função
$chamadas = [];
$rotas = [];
$nomes = [900 => 'novo.com', 901 => 'loja.com', 903 => 'novo.com', 904 => 'nuvem.com', 916 => 'c16.com', 990 => 'b.com', 950 => 'meu.com', 970 => 'x.com'];
$donos = []; // pedido => conta remota; padrão 100
$situacoes = []; // pedido => situação remota; padrão Active
$prazos = [900 => '1800000000', 902 => '1800000000', 903 => '1800000000', 904 => '1800000000']; // pedido => vencimento remoto
$aoBuscar = null; // executado durante a consulta de um pedido
$transporte = function ($m, $url, $corpo) use (&$rotas, &$chamadas, &$donos, &$nomes, &$situacoes, &$aoBuscar, &$prazos) {
    $caminho = preg_replace('~^https://httpapi\.com/api/~', '', strtok($url, '?'));
    $q = $m === 'GET' ? parse_url($url, PHP_URL_QUERY) : $corpo;
    $chamadas[] = [$m, $caminho, $q];
    parse_str($q, $x);
    if (str_ends_with($caminho, '/search.json') && isset($x['order-id'], Rc::FAMILIAS[substr($caminho, 0, -12)])) { if ($aoBuscar) $aoBuscar(); if (is_array($situacoes[$x['order-id']] ?? null)) return $situacoes[$x['order-id']]; return [200, json_encode(['recsindb' => '1', '1' => ['orders.endtime' => $prazos[$x['order-id']] ?? null, 'entity.currentstatus' => $situacoes[$x['order-id']] ?? 'Active', 'orders.orderid' => $x['order-id'], 'entity.customerid' => $donos[$x['order-id']] ?? 100, 'entity.description' => $nomes[$x['order-id']] ?? 'outro.com']])]; }
    $r = $rotas[$caminho] ?? [400, '{"status":"ERROR","message":"rota ' . $caminho . '"}'];
    if ($r instanceof Closure) $r = $r($q);
    return is_int($r[0] ?? null) ? $r : [200, json_encode($r)];
};
$api = new Api('1', 'CHAVE', false, $transporte);
$ultima = function ($trecho) use (&$chamadas) { foreach (array_reverse($chamadas) as $c) if (str_contains($c[1], $trecho)) { parse_str($c[2], $p); return $p; } return null; };
$conta = function ($caminho) use (&$chamadas) { return count(array_filter($chamadas, fn($x) => $x[1] === $caminho)); };

// ---- Cliente HTTP ----
ok(Api::interpretar(200, '123') === 123 && Api::interpretar(200, 'true') === true && Api::interpretar(200, 'tokenABC') === 'tokenABC', 'respostas simples');
ok(Api::interpretar(200, '<int>42</int>') === '42', 'xml simples');
ok(falha(fn() => Api::interpretar(500, '{"status":"ERROR","message":"x"}'), 'x', 'erro da API')->getCode() === 0, 'R19-02: HTTP 500 é incerto mesmo com erro legível');
ok(falha(fn() => Api::interpretar(400, '{"status":"ERROR","message":"x"}'), 'x', 'erro da API')->getCode() === 400, 'erro definitivo');
ok(falha(fn() => Api::interpretar(200, '<hashtable><entry><string>status</string><string>ERROR</string></entry><entry><string>message</string><string>ruim</string></entry></hashtable>'), 'ruim', 'erro xml')->getCode() !== 0, 'erro xml definitivo');
// Resposta conflitante: a falha de fora vale em qualquer rota, e o formato "response" só é aberto nas de e-mail.
foreach (['mail/user/suspend.json', 'orders/suspend.json', 'cloudsites/linux/us/renew.json'] as $rota) {
    $rotas[$rota] = ['actionstatus' => 'Failed', 'response' => ['status' => 'SUCCESS']];
    ok(falha(fn() => $api->executar($rota), 'erro sem descrição', "falha externa em $rota")->getCode() !== 0, "falha externa é recusa em $rota");
    $rotas[$rota] = ['status' => 'ERROR', 'message' => 'fora', 'response' => ['status' => 'SUCCESS']];
    falha(fn() => $api->executar($rota), 'fora', "erro externo em $rota");
    $rotas[$rota] = ['status' => 'Pending', 'response' => ['status' => 'SUCCESS']];
    ok(falha(fn() => $api->executar($rota), 'ResellerClub', "situação externa em $rota")->getCode() === 0, "situação externa desconhecida é incerta em $rota");
}
$rotas['orders/suspend.json'] = ['response' => ['status' => 'SUCCESS']];
ok(falha(fn() => $api->executar('orders/suspend.json'), 'não confirmou', 'envelope fora do e-mail')->getCode() === 0 && $api->get('orders/suspend.json') === ['response' => ['status' => 'SUCCESS']], 'fora do e-mail, "response" fica como na 1.1.1');
$rotas['mail/user/suspend.json'] = ['actionstatus' => 'Success', 'response' => ['status' => 'FAILURE']];
falha(fn() => $api->executar('mail/user/suspend.json'), 'erro sem descrição', 'falha interna com sucesso externo');
foreach ([['response' => ['status' => 'SUCCESS']], ['status' => 'SUCCESS']] as $rotas['mail/user/suspend.json']) ok($api->executar('mail/user/suspend.json')['status'] === 'SUCCESS', 'e-mail: sucesso com e sem "response"');
unset($rotas['mail/user/suspend.json'], $rotas['orders/suspend.json'], $rotas['cloudsites/linux/us/renew.json']);
ok(falha(fn() => Api::interpretar(502, '<html>gw</html>'), '502', 'gateway')->getCode() === 0, 'gateway é incerto');
falha(fn() => Api::interpretar(200, '<html><body>x</body></html>'), 'ilegível', 'html com 200');
falha(fn() => new Api('', ''), 'Credenciais', 'sem credenciais');
$rotas['t.json'] = [];
$api->get('t.json', ['status' => ['Active', 'Suspended'], 'x' => null, 'b' => false]);
ok(end($chamadas)[2] === 'auth-userid=1&api-key=CHAVE&status=Active&status=Suspended&b=false', 'listas repetidas e booleanos');
$rotas['longa.json'] = function ($q) { parse_str($q, $p); $qtd = $p['page-no'] == 1 ? 100 : 50; return ['recsindb' => '150'] + array_fill(1, $qtd, ['a' => 1]); };
ok(count($api->buscar('longa.json')) === 150, 'paginação');
$rotas['longa.json'] = function ($q) { parse_str($q, $p); return $p['page-no'] == 1 ? ['recsindb' => '101'] + array_fill(1, 100, ['a' => 1]) : ['recsindb' => '100']; };
falha(fn() => $api->buscar('longa.json'), 'lista incompleta', 'R12-05: total menor na segunda página');
$rotas['longa.json'] = function ($q) { parse_str($q, $p); return $p['page-no'] == 1 ? ['recsindb' => '101'] + array_fill(1, 100, ['a' => 1]) : ['recsindb' => '102', '1' => ['a' => 1], '2' => ['a' => 1]]; };
falha(fn() => $api->buscar('longa.json'), 'mudou durante', 'R12-05: total maior');
foreach (['-1', -1, '1.5', '1e1', '', null, true] as $x) {
    $rotas['longa.json'] = ['recsindb' => $x];
    falha(fn() => $api->buscar('longa.json'), 'total de registros', 'R26-06: total inválido não é lista vazia');
}
$rotas['longa.json'] = ['recsindb' => '0', '1' => ['a' => 1]];
falha(fn() => $api->buscar('longa.json'), 'mais registros', 'R26-06: linhas além do total');
$rotas['longa.json'] = ['recsindb' => '2', '1' => ['orders.orderid' => '5'], '2' => ['orders.orderid' => '5']];
falha(fn() => $api->buscar('longa.json'), 'mudou durante', 'R12-05: pedido repetido');
$linha = ['orders.orderid' => '5', 'entity.customerid' => '7', 'entity.description' => 'a.com', 'entity.currentstatus' => 'Active'];
$rotas['x/search.json'] = ['recsindb' => '1', '1' => $linha];
ok(count($api->buscar('x/search.json')) === 1, 'R24-01: linha completa passa');
foreach (array_keys($linha) as $campo) {
    $rotas['x/search.json'] = ['recsindb' => '1', '1' => array_diff_key($linha, [$campo => 1])];
    falha(fn() => $api->buscar('x/search.json'), "sem $campo", "R24-01: linha sem $campo não vira lista vazia");
}

ok(falha(fn() => Api::interpretar(503, '{"status":"ERROR","message":"x"}'), 'x', 'gateway com JSON')->getCode() === 0, 'C03: erro legível de gateway é incerto');
ok(falha(fn() => Api::interpretar(500, '{"message":"x"}'), '500', 'erro sem status')->getCode() === 0, 'C03: 500 sem erro explícito é incerto');
ok(falha(fn() => Api::interpretar(408, '{"status":"ERROR","message":"x"}'), 'x', 'R4-01')->getCode() === 0, 'R4-01: 408 legível é incerto');
foreach (['false' => 1, 'null' => 0, '{broken' => 0, '' => 0, '{"x":1}' => 0, '[]' => 0] as $corpo => $codigo) {
    $rotas['op.json'] = [200, (string) $corpo];
    ok(falha(fn() => $api->executar('op.json'), '', "A01 $corpo")->getCode() === $codigo, "A01: \"$corpo\" não é sucesso");
}
$rotas['op.json'] = [200, 'true'];
ok($api->executar('op.json') === true, 'A01: sucesso confirmado');
$senha = 'a&b "c/ç+1';
foreach ([$senha, rawurlencode($senha), urlencode($senha), htmlspecialchars($senha, ENT_QUOTES)] as $forma) {
    $rotas['op.json'] = [400, json_encode(['status' => 'ERROR', 'message' => "ruim: $forma CHAVE"])];
    ok(falha(fn() => $api->post('op.json', ['passwd' => $senha]), 'omitida', 'M01')->getCode() === 400, 'M01: o código de recusa é mantido');
}
$rotas['op.json'] = [500, json_encode(['status' => 'ERROR', 'message' => 'ruim: CHAVE'])];
ok(falha(fn() => $api->post('op.json'), 'ruim', 'M01')->getMessage() === 'ResellerClub: ruim: ***', 'M01: chave fora da mensagem');
$rotas['op.json'] = [500, '{"status":"ERROR","message":{"passwd":"Ab1!&quot;/xyz"}}'];
$rotas['chave.json'] = ['status' => 'Invalid API key: CHAVE'];
ok(!str_contains(falha(fn() => $api->executar('chave.json'), 'não confirmou', 'R20-04')->getMessage(), 'CHAVE'), 'R20-04: situação da resposta não devolve a chave');
$rotas['senha.json'] = ['status' => 'Invalid password: Abc123!xyz'];
ok(!str_contains(falha(fn() => $api->executar('senha.json', ['new-passwd' => 'Abc123!xyz']), 'não confirmou', 'R16-02')->getMessage(), 'xyz'), 'R16-02: situação da resposta não devolve a senha');
ok(!str_contains(falha(fn() => $api->post('op.json', ['passwd' => 'Ab1!"/xyz']), 'omitida', 'R13-02')->getMessage(), 'xyz'), 'R13-02: resposta aninhada não devolve a senha');
$rotas['op.json'] = [500, '<hashtable><entry><string>status</string><string>ERROR</string></entry><entry><string>message</string><string>ruim Ab1!"&amp;amp;xyz</string></entry></hashtable>'];
ok(falha(fn() => $api->post('op.json', ['passwd' => 'Ab1!"&xyz']), 'omitida', 'R4-09')->getCode() === 0 && !str_contains(end($log), 'xyz'), 'R4-09: senha com entidades fora da mensagem e do log');
$rotas['customers/pin.json'] = [200, '<hashtable><entry><string>pin</string><string>4321'];
falha(fn() => $api->get('customers/pin.json'), 'ilegível', 'R17-06');
ok(!str_contains(end($log), '4321') && str_contains(end($log), 'HTTP 200'), 'RC-10, R8-11, R17-06: resposta com PIN fora do log, mesmo truncada');
$rotas['curta.json'] = ['recsindb' => '3'];
falha(fn() => $api->buscar('curta.json'), 'incompleta', 'lista incompleta não passa por completa');

// ---- Dados base ----
ok(seixastecrc_activate()['status'] === 'success' && seixastecrc_activate()['status'] === 'success', 'ativação repetível');
Manager::table('tblcurrencies')->insert([['id' => 1, 'code' => 'BRL', 'rate' => 1], ['id' => 2, 'code' => 'USD', 'rate' => 0.2]]);
Manager::table('tblclients')->insert([['id' => 1, 'firstname' => 'Ana', 'lastname' => 'Souza', 'email' => 'ana@ex.com', 'status' => 'Active'], ['id' => 2, 'firstname' => 'Bia', 'lastname' => 'Lima', 'email' => 'bia@ex.com', 'status' => 'Active']]);
conf('moeda', 'BRL');
$cli = fn($id, $e) => ['customer.customerid' => (string) $id, 'customer.username' => $e, 'customer.name' => 'N'];
$rotas['customers/search.json'] = function ($q) use ($cli) { parse_str($q, $p); $t = [$cli(100, 'ana@ex.com'), $cli(300, 'caio@ex.com')];
    if (isset($p['username'])) $t = array_values(array_filter($t, fn($c) => $c['customer.username'] === $p['username']));
    return ['recsindb' => (string) count($t)] + array_combine(range(1, max(1, count($t))), $t ?: [null]); };
$rotas['customers/v2/signup.xml'] = [200, '<int>200</int>'];

// ---- Clientes ----
$c = new Clientes($api);
falha(fn() => $c->garantir(1), 'Confirme o vínculo', 'A05: e-mail igual não liga as contas sozinho');
ok($ultima('signup') === null && $c->comparar()['confirmar']['1-100']['conta'] === 100, 'A05: par sugerido para confirmação');
$par = fn($conta) => ['conta' => $conta] + (array) Manager::table('tblclients')->where('id', 1)->first(['id', 'firstname', 'lastname', 'email']);
falha(fn() => $c->vincular($par(200)), 'que você conferiu', 'RC-07: par diferente do conferido é recusado');
$x = $par(100);
Manager::table('tblclients')->where('id', 1)->update(['lastname' => 'Outra Pessoa']);
falha(fn() => $c->vincular($x), 'mudou no WHMCS', 'R34-02: titular trocado durante a consulta');
ok(Clientes::vinculado(1) === null, 'R34-02: vínculo não é gravado');
Manager::table('tblclients')->where('id', 1)->update(['lastname' => $x['lastname']]);
ok($c->vincular($par(100)) === 100 && $c->garantir(1) === 100, 'A05: vínculo confirmado');
Manager::table('tblclients')->where('id', 1)->update(['email' => 'outra@ex.com']);
ok($c->garantir(1) === 100 && $ultima('signup') === null, 'A05: trocar o e-mail não troca a conta');
Manager::table('tblclients')->where('id', 1)->update(['email' => 'ana@ex.com']);
$visto = (array) Manager::table('tblclients')->where('id', 2)->first(['id', 'email']);
falha(fn() => $c->garantir(2, ['email' => 'antigo@ex.com'] + $visto), 'mudou no WHMCS', 'R29-04: e-mail trocado durante o lote');
ok($ultima('signup') === null, 'R29-04: conta não é criada com o e-mail não conferido');
$signup = $rotas['customers/v2/signup.xml'];
$busca = $rotas['customers/search.json'];
$email2 = $visto['email'];
$troca = fn($r) => function ($q) use ($r) { Manager::table('tblclients')->where('id', 2)->update(['email' => 'novo@ex.com']); return $r instanceof Closure ? $r($q) : $r; };
$rotas['customers/search.json'] = $troca($busca);
falha(fn() => $c->garantir(2), 'Nada foi enviado', 'R35-02: e-mail trocado durante a busca');
ok($ultima('signup') === null, 'R35-02: conta não é criada');
$rotas['customers/search.json'] = $busca;
Manager::table('tblclients')->where('id', 2)->update(['email' => $email2]);
$rotas['customers/v2/signup.xml'] = $troca($signup);
falha(fn() => $c->garantir(2), 'o vínculo não foi gravado', 'R35-02: e-mail trocado durante o cadastro remoto');
ok(Clientes::vinculado(2) === null, 'R35-02: sem vínculo');
$rotas['customers/v2/signup.xml'] = $signup;
Manager::table('tblclients')->where('id', 2)->update(['email' => $email2]);
ok($c->garantir(2, $visto) === 200, 'cliente novo');
$s = $ultima('signup');
ok($s['phone-cc'] === '55' && $s['phone'] === '8199999999' && $s['address-line-1'] === 'Rua A & B' && $s['company'] === 'Ana Souza' && strlen($s['passwd']) === 15, 'dados do cadastro');
for ($i = 0; $i < 50; $i++) ok(preg_match('/^(?=.*[A-Z])(?=.*[a-z])(?=.*\d)(?=.*[!@#%+]).{15}$/', Clientes::senhaAleatoria()), 'senha');
ok(!str_contains(json_encode($log), 'CHAVE') && !str_contains(json_encode($log), $s['passwd']), 'chave e senha fora do log');
$cmp = $c->comparar();
ok(array_keys($cmp['importar']) === [300] && $cmp['exportar'] === [] && $cmp['confirmar'] === [], 'comparação de clientes');
$visto = $cmp['importar'][300];
$rotas['customers/details-by-id.json'] = ['username' => 'outra@empresa.com', 'name' => $visto['customer.name'] ?? 'Caio'];
falha(fn() => $c->importar($visto), 'mudou na ResellerClub', 'R17-05: cadastro trocado depois da lista');
$rotas['customers/details-by-id.json']['username'] = $visto['customer.username'];
ok($c->importar($visto) === 3, 'importa o cliente conferido');
Manager::table(Clientes::TABELA)->where('cliente', 3)->delete();

// ---- Preços de TLD ----
ok(Precos::mapaTlds(['domorder' => [['domcno' => ['com']], ['dotinfo3' => ['com.br', '.net.br']]]]) === ['com' => 'domcno', 'com.br' => 'dotinfo3', 'net.br' => 'dotinfo3'], 'mapa de TLDs');
$dom = fn($a, $r) => ['addnewdomain' => ['1' => "$a", '2' => "$a"], 'renewdomain' => ['1' => "$r"], 'addtransferdomain' => ['1' => "$r"], 'restoredomain' => ['1' => '300']];
ok(Precos::calcular(['addnewdomain' => ['2' => '10'], 'renewdomain' => ['2' => '10'], 'addtransferdomain' => ['1' => '9', '2' => '10']])['transfer'] === [1 => 9.0, 2 => 20.0], 'R23-05: transferência de 2 anos entra no cálculo');
$tel = ['addnewdomain' => ['1' => '50', '2' => '45'], 'renewdomain' => ['1' => '70']];
ok(Precos::calcular($tel)['register'] === [1 => 50.0, 2 => 90.0] && Precos::calcular($tel, 20)['register'] === [1 => 20.0, 2 => 90.0] && Precos::calcular($dom(0, 70)) === null, 'preço escalonado');
foreach (['123', ['10', '20'], [], null, 5, true] as $ruim) {
    $x = Precos::calcular(['addnewdomain' => $ruim, 'renewdomain' => ['1' => '10']]);
    $y = Precos::calcular(['addnewdomain' => ['1' => '10'], 'renewdomain' => ['1' => '10'], 'addtransferdomain' => $ruim, 'restoredomain' => $ruim]);
    ok($x === null && $y['transfer'] === [] && $y['redemption'] === 0.0, 'R28-02: ação que não é mapa de períodos');
    foreach ([['resellerhosting' => $ruim], ['resellerhosting' => ['plans' => $ruim]], ['resellerhosting' => ['7' => $ruim]], ['resellerhosting' => ['7' => ['add' => $ruim, 'renew' => ['1' => '9']]]]] as $t) {
        ok(Precos::periodos($t, 'resellerhosting/linux/us', '7', 'total') === [], 'R28-02: produto malformado');
    }
    ok(Precos::periodos(['eeliteus' => ['email_account_ranges' => $ruim]], 'eelite/us', '', 'total') === [] && Precos::periodos(['eeliteus' => ['email_account_ranges' => ['1-5' => $ruim]]], 'eelite/us', '', 'total') === [], 'R28-02: faixa malformada');
}
foreach ([['price' => '100.00'], '100,00', 'INF', '1e999', '-5', true, '0.001'] as $ruim) {
    $x = Precos::calcular(['addnewdomain' => ['1' => $ruim, '2' => '45'], 'renewdomain' => ['1' => '70'], 'restoredomain' => ['1' => $ruim]], 20);
    ok($x['register'] === [2 => 90.0] && $x['redemption'] === 0.0, 'R25-02: preço de domínio ilegível fica de fora');
    foreach ([['add' => $ruim, 'renew' => '9'], ['add' => '9', 'renew' => $ruim]] as $par) {
        ok(Precos::periodos(['resellerhosting' => ['7' => ['add' => ['1' => $par['add'], '3' => '30'], 'renew' => ['1' => $par['renew'], '3' => '28']]]], 'resellerhosting/linux/us', '7', 'total') === [3 => 30.0], 'R25-02: preço de produto ilegível invalida o período');
    }
}
foreach ([[], ['1' => 0], ['1' => '0.00'], ['1' => '']] as $renova) {
    ok(Precos::periodos(['resellerhosting' => ['7' => ['add' => ['1' => '100', '3' => '30'], 'renew' => $renova + ['3' => '28']]]], 'resellerhosting/linux/us', '7', 'total') === [3 => 30.0], 'R26-02: sem preço de renovação o período não vale');
}
$conv = fn($valor, $taxa) => (new ReflectionMethod(Precos::class, 'porMoeda'))->invoke(null, [12 => $valor], (object) ['rate' => 1, 'code' => 'BRL'], [(object) ['id' => 2, 'rate' => $taxa, 'code' => 'USD']])[2]['annually'];
ok($conv(0.03, 0.2) === 0.01, 'R26-03: menor preço convertido');
falha(fn() => $conv(0.02, 0.2), 'vira zero em USD', 'R26-03');
$rotas['products/category-keys-mapping.json'] = ['domorder' => [['domcno' => ['com']], ['dotnet' => ['net']], ['dotorg' => ['org']]]];
$faixa = fn($v) => ['add' => ['1' => $v, '12' => $v], 'renew' => ['1' => $v, '12' => $v]];
$rotas['products/customer-price.json'] = ['domcno' => $dom(55, 65), 'dotnet' => $dom(80, 75), 'dotorg' => $dom(40, 45),
    'eeliteus' => ['email_account_ranges' => ['1-5' => $faixa(10), '6-25' => $faixa(8)]],
    'cloudsites' => ['plans' => ['300109' => ['add' => ['12' => 20.5], 'renew' => ['12' => 25]]]], 'resellerhosting' => ['7' => ['add' => ['3' => 30], 'renew' => ['3' => 28], 'ssl' => 0]]];
$rotas['products/plan-details.json'] = ['resellerhosting' => ['7' => ['name' => 'Revenda A']]];
Manager::table('tbldomainpricing')->insert([['id' => 1, 'extension' => '.com', 'autoreg' => 'resellerclub'], ['id' => 2, 'extension' => '.net', 'autoreg' => 'resellerclub'], ['id' => 3, 'extension' => '.org', 'autoreg' => 'outro']]);
$p = new Precos($api);
$dif = $p->diferencasTlds();
ok(array_keys($dif) === ['com', 'net'] && !$dif['com']['alerta'] && $dif['net']['alerta'], 'só TLDs da ResellerClub; variação alta retida');
ok($dif['com']['novo'] === ['register' => [1 => 55.0, 2 => 110.0], 'renew' => [1 => 65.0], 'transfer' => [1 => 65.0]], 'só períodos já vendidos');
$usd = $tldUsd;
$tldUsd['com']['renew'][1] = '30.00';
ok($p->diferencasTlds()['com']['alerta'], 'M06: limite de 50% vale para todas as moedas');
$tldUsd = $usd;
$antes = $rotas['products/customer-price.json'];
$rotas['products/customer-price.json']['domcno'] = ['addnewdomain' => ['2' => '120'], 'renewdomain' => ['2' => '140']];
$x = $p->diferencasTlds()['com'];
ok(str_contains($x['aviso'], 'mantidos como estão: register 1 ano(s), renew 1 ano(s)') && $x['novo']['register'] === [1 => 50.0, 2 => 240.0], 'R19-05, R22-02: período sem preço fica como está; o de 2 anos usa o próprio valor');
// Registro de 1 ano sem preço remoto; o resto igual ao WHMCS, menos o USD desse período, dentro dos 50%.
$rotas['products/customer-price.json']['domcno'] = ['addnewdomain' => ['2' => '50'], 'renewdomain' => ['1' => '60'], 'addtransferdomain' => ['1' => '60']];
$tldUsd['com']['register'][1] = '14.00';
$x = $p->diferencasTlds()['com'];
ok($x['mudancas'] === [['register', 1, 14.0, 10.0, 'USD']] && $x['alerta'] && str_contains($x['aviso'], 'refeitos pela cotação') && !str_contains($x['aviso'], '50%'), 'R31-05: outra moeda de período sem preço remoto fica retida no cron');
$registroCom = $tldUsd['com']['register'][1] = '0.00';
$x = $p->diferencasTlds()['com'];
ok(str_contains($x['aviso'], 'mantidos como estão: register 1 ano(s)') && !$x['mudancas'], 'R34-05: período gratuito sem preço remoto também é avisado');
$registroCom = null;
$tldUsd = $usd;
$rotas['products/customer-price.json']['domcno'] = $dom(50, 60);
$tldUsd['com']['register'][1] = '14.00';
Manager::connection()->enableQueryLog();
Manager::connection()->flushQueryLog();
$x = $p->diferencasTlds()['com']['mudancas'];
ok(count(array_filter(Manager::getQueryLog(), fn($q) => str_contains($q['query'], 'tblcurrencies'))) === 1, 'R8-07: cálculo e conferência usam uma leitura só das taxas');
Manager::connection()->disableQueryLog();
ok($x === [['register', 1, 14.0, 10.0, 'USD'], ['register', 2, 20.0, 22.0, 'USD']] || in_array(['register', 1, 14.0, 10.0, 'USD'], $x, true), 'R4-06: divergência só na moeda secundária aparece');
$rotas['products/customer-price.json'] = $antes;
$tldUsd = $usd;
$whmcs = [];
conf('cron_precos', 'on');
Rotinas::diaria($api);
$g = array_values(array_filter($whmcs, fn($x) => $x[0] === 'CreateOrUpdateTLD'));
ok(count($g) === 1 && $g[0][1]['extension'] === '.com' && !isset($g[0][1]['auto_registrar']), 'cron grava só o que passou no limite');
ok(str_contains(end($whmcs)[1]['custommessage'], 'retidos para revisão manual net'), 'cron avisa o retido');

$v = $tldUsd;
$tldUsd['com']['renew'][1] = '0.01';
$antes = $rotas['products/customer-price.json'];
$rotas['products/customer-price.json']['domcno']['renewdomain'][1] = '60.01';
$rotas['products/customer-price.json']['domcno']['addnewdomain'][1] = '50.00';
$x = $p->diferencasTlds()['com'];
ok(in_array(['renew', 1, 60.0, 60.01], $x['mudancas'], true), 'RC-15: diferença de um centavo aparece');
ok($x['alerta'], 'RC-14: moeda secundária conta mesmo com diferença pequena');
$rotas['products/customer-price.json'] = $antes;
$tldUsd = $v;

// ---- Produtos ----
falha(fn() => $p->planos(), 'Preço de produto', 'preço de produto bloqueado até conferir');
conf('preco_produto', 'indefinido');
falha(fn() => $p->planos(), 'Preço de produto', 'indefinido também bloqueia');
$antes = count($chamadas);
falha(fn() => $p->diferencasProdutos(), 'Preço de produto', 'R21-05');
ok(count($chamadas) === $antes + 1, 'R21-05: a tabela é consultada, para comparar no Module Log');
conf('preco_produto', 'mensal');
$pl = $p->planos();
ok($pl['eelite/us|']['precos'] === [1 => 10.0, 12 => 120.0] && $pl['cloudsites/linux/us|300109']['precos'] === [12 => 300.0] && $pl['resellerhosting/linux/us|7']['precos'] === [3 => 90.0] && str_contains($pl['resellerhosting/linux/us|7']['nome'], 'Revenda A'), 'planos e preços');
ok($p->criarProduto($pl['eelite/us|'], 1) === 500, 'produto criado');
$ap = array_values(array_filter($whmcs, fn($x) => $x[0] === 'AddProduct'))[0][1];
ok($ap['hidden'] === true && $ap['pricing'][1]['annually'] === 120.0 && $ap['pricing'][2]['annually'] === 24.0 && $ap['pricing'][1]['quarterly'] === -1, 'preço por moeda');
Manager::table('tblproducts')->insert([['id' => 500, 'name' => 'Email', 'servertype' => 'seixastecrc', 'configoption1' => 'eelite/us', 'configoption2' => '', 'configoption3' => '2'], ['id' => 501, 'name' => 'Cloud', 'servertype' => 'seixastecrc', 'configoption1' => 'cloudsites/linux/us', 'configoption2' => '300109', 'configoption3' => '']]);
Manager::table('tblpricing')->insert(['type' => 'product', 'currency' => 1, 'relid' => 500, 'monthly' => 18, 'quarterly' => -1, 'semiannually' => -1, 'annually' => 240, 'biennially' => 5, 'triennially' => -1]);
$dp = $p->diferencasProdutos();
ok($dp[500]['mudancas'] === [['produto', 'monthly (moeda 1)', 18.0, 20.0]], 'diferença de produto usa contas incluídas');
Manager::table('tblpricing')->where('type', 'product')->where('relid', 500)->update(['currency' => 2]);
falha(fn() => $p->gravarProduto($dp[500]), 'O preço mudou', 'R29-03: linha de preço reassociada a outra moeda');
Manager::table('tblpricing')->where('type', 'product')->where('relid', 500)->update(['currency' => 1]);
ok(!Precos::exagerada(0.30, 0.45) && Precos::exagerada(0.30, 0.46) && !Precos::exagerada(0.30, 0.15) && Precos::exagerada(0, 1), 'R29-05: exatamente 50% não é retido');
falha(fn() => $p->gravarProduto(['cotacoes' => [1 => 1, 2 => 0.3]] + $dp[500]), 'A cotação', 'R5-10, R30-05');
$p->gravarProduto($dp[500]);
falha(fn() => $p->gravarProduto($dp[500]), 'O preço mudou', 'R2-07: preço alterado depois da comparação não é sobrescrito');
ok($p->diferencasProdutos() === [], 'preço gravado');
Manager::table('tblproducts')->where('id', 500)->update(['configoption2' => '20']);
falha(fn() => $p->gravarProduto($dp[500]), 'A configuração do produto mudou', 'R6-10');
Manager::table('tblproducts')->where('id', 500)->update(['configoption2' => '']);
falha(fn() => $p->criarProduto($pl['eelite/us|'], 1), 'Já existe um produto', 'R2-13: reenvio não duplica produto');
Manager::table('tblpricing')->where('type', 'product')->where('relid', 500)->update(['monthly' => 18]);
$dp = $p->diferencasProdutos();
$gid7 = Manager::table('tblproductconfiglinks')->where('pid', 500)->value('gid');
Manager::table('tblproductconfiglinks')->insert(['gid' => $gid7, 'pid' => 777]);
falha(fn() => $p->gravarProduto($dp[500]), 'A configuração do produto mudou', 'R7-07: opção compartilhada depois da comparação');
Manager::table('tblproductconfiglinks')->where('pid', 777)->delete();
Manager::table('tblproductconfigoptions')->where('gid', $gid7)->update(['optionname' => 'backup|Backup']);
falha(fn() => $p->gravarProduto($dp[500]), 'A configuração do produto mudou', 'R9-06: opção com outra finalidade');
Manager::table('tblproductconfigoptions')->where('gid', $gid7)->update(['optionname' => 'contas|Contas adicionais']);
conf('preco_produto', 'total');
falha(fn() => $p->gravarProduto($dp[500]), 'configuração de preços', 'R9-04: interpretação do preço mudou');
conf('preco_produto', 'mensal');
$p->gravarProduto($dp[500]);
$sub7 = Manager::table('tblproductconfigoptionssub as s')->join('tblproductconfigoptions as o', 'o.id', '=', 's.configid')->where('o.gid', $gid7)->value('s.id');
Manager::table('tblproductconfiglinks')->where('gid', $gid7)->update(['pid' => 501]);
$dp = $p->diferencasProdutos();
ok(!isset($dp[501]) || !array_filter($dp[501]['mudancas'], fn($x) => $x[0] === 'conta adicional'), 'R10-05: opção de contas não recebe preço de hospedagem');
Manager::table('tblproductconfiglinks')->where('gid', $gid7)->update(['pid' => 500]);
$links = Manager::table('tblproductconfiglinks')->get()->map(fn($x) => (array) $x)->all();
Manager::table('tblproductconfiglinks')->delete();
ok(Precos::existentes()['eelite/us|'] === 0, 'R3-11: produto publicado sem opção não é mexido');
Manager::table('tblproducts')->where('id', 500)->update(['hidden' => 1]);
$whmcs = [];
falha(fn() => $p->criarProduto($pl['eelite/us|'], 1), 'produto a completar mudou', 'R13-08: tela sem o produto incompleto');
$pl = $p->planos();
falha(fn() => $p->criarProduto(['produto' => 600] + $pl['eelite/us|'], 1), 'produto a completar mudou', 'R13-08: outro produto');
Manager::table('tblpricing')->where('type', 'product')->where('relid', 500)->update(['monthly' => 18]);
falha(fn() => $p->criarProduto($pl['eelite/us|'], 1), 'não é mais o da ResellerClub', 'R18-05: produto com preço antigo não recebe a opção com preço novo');
Manager::table('tblpricing')->where('type', 'product')->where('relid', 500)->update(['monthly' => 20]);
falha(fn() => $p->criarProduto($pl['eelite/us|'], 1), 'não oferece mais', 'R21-01: ciclo vendido sem preço na ResellerClub');
ok(!Manager::table('tblproductconfiglinks')->where('pid', 500)->exists(), 'R21-01: opção não é criada');
Manager::table('tblpricing')->where('type', 'product')->where('relid', 500)->update(['biennially' => -1]);
ok($p->criarProduto($pl['eelite/us|'], 1) === 500 && !in_array('AddProduct', array_column($whmcs, 0), true) && Precos::existentes()['eelite/us|'] === 0, 'R3-11: repetição só completa a opção de contas');
Manager::table('tblproductconfiglinks')->delete();
Manager::table('tblproductconfiglinks')->insert($links);

$x = $p->diferencasTlds()['com'];
$tldUsd['com']['register'][1] = '11.00';
falha(fn() => $p->gravarTld('com', $x['novo'], antes: $x['antes']), 'O preço mudou', 'R2-07: TLD alterado depois da comparação');
$tldUsd['com']['register'][1] = '10.00';
Manager::table('tblcurrencies')->where('id', 2)->update(['rate' => 0]);
falha(fn() => $p->planos(), 'cotação inválida', 'R24-06: moeda com cotação zero não gera preço zerado');
Manager::table('tblcurrencies')->where('id', 2)->update(['rate' => 0.3]);
falha(fn() => $p->gravarTld('com', $x['novo'], antes: $x['antes']), 'A cotação', 'R3-09');
Manager::table('tblcurrencies')->where('id', 2)->update(['rate' => 0.2, 'code' => 'EUR']);
falha(fn() => $p->gravarTld('com', $x['novo'], antes: $x['antes']), 'A cotação', 'R28-05: código da moeda secundária trocado');
Manager::table('tblcurrencies')->where('id', 2)->update(['code' => 'USD']);
Manager::table('tblcurrencies')->where('id', 2)->update(['rate' => 0.2]);
conf('moeda', 'USD');
falha(fn() => $p->gravarTld('com', $x['novo'], antes: $x['antes']), 'moeda de venda', 'R6-06');
conf('moeda', 'BRL');
$gid = Manager::table('tblproductconfiglinks')->where('pid', 500)->value('gid');
Manager::table('tblproductconfiglinks')->insert(['gid' => $gid, 'pid' => 501]);
Manager::table('tblpricing')->where('type', 'configoptions')->update(['monthly' => 1]);
$dp = $p->diferencasProdutos();
ok($dp[500]['alerta'] && $dp[500]['linhas'] === [] && str_contains($dp[500]['aviso'], 'compartilhada'), 'M05: opção compartilhada não é regravada');
Manager::table('tblproductconfiglinks')->where('pid', 501)->delete();

// ---- Domínios ----
$transf = ['c' => 100, 'dt' => '1790000000'];
$rotas['domains/search.json'] = function ($q) use (&$transf) { $d = fn($nAntes, $c, $s = 'Active', $dt = '1700000000') => ['orders.creationdt' => $dt, 'entity.description' => $nAntes, 'orders.orderid' => '1' . strlen($nAntes), 'entity.customerid' => "$c", 'orders.creationtime' => '1700000000', 'orders.endtime' => '1800000000', 'entity.currentstatus' => $s];
    if (str_contains($q, 'domain-name=')) { parse_str($q, $x); return ['recsindb' => '1', '1' => $d($x['domain-name'], $transf['c'], 'Active', $transf['dt'])]; }
    return str_contains($q, 'status=Active') ? ['recsindb' => '3', '1' => $d('novo.com', 100), '2' => $d('meu.com', 100), '3' => $d('orfao.com', 300)] : ['recsindb' => '1', '1' => $d('raa.com', 100, 'Pending Verification')]; };
Manager::table('tbldomains')->insert([['id' => 1, 'userid' => 2, 'domain' => 'meu.com', 'registrar' => 'resellerclub', 'status' => 'Active', 'orderid' => 1], ['id' => 2, 'userid' => 1, 'domain' => 'vem.com', 'registrar' => 'resellerclub', 'status' => 'Pending Transfer', 'orderid' => 2]]);
Manager::table('tblorders')->insert(['id' => 2, 'status' => 'Active', 'date' => date('Y-m-d H:i:s', 1790000000 - 60)]);
$d = new Dominios($api);
$f = $d->faltantes();
ok(array_keys($f) === ['novo.com', 'orfao.com'] && $f['novo.com']['cliente'] == 1 && $f['orfao.com']['cliente'] === null, 'domínios faltantes');
$whmcs = [];
ok($d->importar($f['novo.com'], 'pix') === 77, 'importa domínio');
$anos = fn($x) => (new ReflectionMethod($d, 'anos'))->invoke(null, $x, 1);
ok($anos('a.com') === 1, 'R16-04: período de renovação vendido');
falha(fn() => $anos('a.ai'), 'por 2 ano(s)', 'R16-04, R17-03: .ai só com preço de 3 anos');
falha(fn() => $anos('a.com.br'), '.com.br', 'R16-04: TLD composto sem preço');
$whmcs = array_values(array_filter($whmcs, fn($x) => $x[0] !== 'GetTLDPricing'));
ok($whmcs[0][1]['noinvoice'] === true && $whmcs[1][1]['sendregistrar'] === false && $whmcs[2][1]['expirydate'] === date('Y-m-d', 1800000000), 'importação sem fatura e sem registro');
falha(fn() => $d->importar($f['novo.com'], 'pix'), 'já existe', 'RC-13: domínio criado por outra execução não é duplicado');
ok(!Importacoes::abertas(), 'RC-13: recusa não deixa pendência');
Manager::table('tbldomains')->where('id', 77)->delete();
falha(fn() => $d->importar($f['orfao.com'], 'pix'), 'importe ou confirme antes', 'domínio sem cliente');
falha(fn() => $d->importar(['status' => 'Suspended'] + $f['novo.com'], 'pix'), 'Suspended', 'M02: domínio suspenso não entra como ativo');
$transf['c'] = 300;
$whmcs = [];
falha(fn() => $d->importar($f['novo.com'], 'pix'), 'mudou na ResellerClub', 'R8-08');
ok(array_column($whmcs, 0) === ['GetTLDPricing', 'AddOrder'], 'R8-08: domínio transferido não é ativado');
$transf['c'] = 100;
Importacoes::descartar('dominio:novo.com');
Manager::table('tbldomains')->where('id', 77)->delete();
$falhaWhmcs = 'AcceptOrder';
falha(fn() => $d->importar($f['novo.com'], 'pix'), 'use Retomar', 'R4-08');
$falhaWhmcs = '';
Manager::table('tbldomains')->where('id', 77)->update(['userid' => 2]);
$whmcs = [];
Manager::table('tbldomains')->where('id', 77)->update(['userid' => 1, 'expirydate' => '2031-01-01']);
falha(fn() => Importacoes::retomar($api, 'dominio:novo.com'), 'expiração foi alterado', 'R23-03, R23-04: ajuste feito antes de aceitar o pedido');
ok(!in_array('AcceptOrder', array_column($whmcs, 0), true), 'R23-04: pedido não é aceito');
$reg = Manager::table('tbldomains')->where('id', 77)->value('registrar');
Manager::table('tbldomains')->where('id', 77)->update(['expirydate' => null, 'registrar' => 'outro']);
falha(fn() => Importacoes::retomar($api, 'dominio:novo.com'), 'registrador foi alterado', 'R25-03: registrador trocado pelo administrador');
Manager::table('tbldomains')->where('id', 77)->update(['userid' => 2, 'registrar' => $reg]);
falha(fn() => Importacoes::retomar($api, 'dominio:novo.com'), 'não corresponde mais', 'R4-08');
Manager::table('tbldomains')->where('id', 77)->update(['userid' => 1, 'orderid' => 10]);
falha(fn() => Importacoes::retomar($api, 'dominio:novo.com'), 'pedido de origem', 'R13-07: domínio reassociado a outro pedido');
ok(!in_array('AcceptOrder', array_column($whmcs, 0), true), 'R4-08: pedido não é aceito antes da validação');
Importacoes::descartar('dominio:novo.com');
Manager::table('tbldomains')->where('id', 77)->delete();
$aoChamar = function ($c) { if ($c === 'AcceptOrder') Manager::table('tbldomains')->where('id', 77)->update(['status' => 'Active', 'nextduedate' => '2030-06-01']); };
$whmcs = [];
foreach (['importar' => fn() => $d->importar($f['novo.com'], 'pix'), 'retomar' => fn() => Importacoes::retomar($api, 'dominio:novo.com')] as $x => $faz) falha($faz, 'vencimento foi alterado', "R27-03: ajuste feito enquanto o pedido era aceito, ao $x");
ok(!in_array('UpdateClientDomain', array_column($whmcs, 0), true), 'R27-03: ajuste não é sobrescrito');
$aoChamar = null;
Importacoes::descartar('dominio:novo.com');
Manager::table('tbldomains')->where('id', 77)->delete();
$falhaWhmcs = 'UpdateClientDomain';
$whmcs = [];
falha(fn() => $d->importar($f['novo.com'], 'pix'), 'use Retomar', 'M04: importação interrompida');
$falhaWhmcs = '';
foreach (['Cancelled', 'Fraud'] as $st) {
    Manager::table('tblorders')->where('id', 9)->update(['status' => $st]);
    falha(fn() => Importacoes::retomar($api, 'dominio:novo.com'), $st, "R3-05: pedido $st não é ativado");
}
Manager::table('tblorders')->where('id', 9)->update(['status' => 'Active']);
$transf['c'] = 300;
falha(fn() => Importacoes::retomar($api, 'dominio:novo.com'), 'importe ou confirme', 'RC-12: dono remoto mudou');
$transf['c'] = 100;
$dados = Manager::table(Importacoes::TABELA)->where('chave', 'dominio:novo.com')->value('dados');
Manager::table(Importacoes::TABELA)->where('chave', 'dominio:novo.com')->update(['dados' => str_replace('"pedido":' . $f['novo.com']['pedido'], '"pedido":900', $dados)]);
foreach ([1, 2] as $vez) falha(fn() => Importacoes::retomar($api, 'dominio:novo.com'), 'não é mais o da importação', "R19-03: domínio registrado de novo, tentativa $vez");
Manager::table(Importacoes::TABELA)->where('chave', 'dominio:novo.com')->update(['dados' => $dados]);
Manager::table('tbldomains')->where('id', 77)->update(['registrationperiod' => 3]);
falha(fn() => Importacoes::retomar($api, 'dominio:novo.com'), 'período diferente', 'R21-04: período alterado depois da interrupção');
Manager::table('tbldomains')->where('id', 77)->update(['registrationperiod' => 1]);
$estado = Manager::table(Importacoes::TABELA)->where('chave', 'dominio:novo.com')->value('estado');
Manager::table(Importacoes::TABELA)->where('chave', 'dominio:novo.com')->update(['estado' => json_encode(['situação' => 'Active', 'vencimento' => '2027-01-15', 'expiração' => '2027-01-15', 'registro' => ''])]);
falha(fn() => Importacoes::retomar($api, 'dominio:novo.com'), 'alterado no WHMCS durante a importação', 'R24-05: volta ao valor anterior também é ajuste');
Manager::table(Importacoes::TABELA)->where('chave', 'dominio:novo.com')->update(['estado' => $estado]);
$local = (array) Manager::table('tbldomains')->where('id', 77)->first(['status', 'nextduedate']);
Manager::table('tbldomains')->where('id', 77)->update(['status' => 'Active', 'nextduedate' => '2030-01-01']);
falha(fn() => Importacoes::retomar($api, 'dominio:novo.com'), 'alterado no WHMCS durante a importação', 'R22-05: ajuste do administrador no domínio não é sobrescrito');
Manager::table('tbldomains')->where('id', 77)->update($local);
$semPreco = true;
$antes = count($whmcs);
falha(fn() => Importacoes::retomar($api, 'dominio:novo.com'), 'preço de renovação', 'R20-06: preço removido depois da interrupção');
ok(!in_array('UpdateClientDomain', array_column(array_slice($whmcs, $antes), 0), true), 'R20-06: domínio não é ativado');
$semPreco = false;
Manager::table('tbldomains')->insert(['id' => 78, 'userid' => 2, 'domain' => 'novo.com', 'registrar' => 'outro', 'status' => 'Active']);
falha(fn() => Importacoes::retomar($api, 'dominio:novo.com'), 'há outro cadastro', 'R30-03: domínio cadastrado de novo durante a importação');
ok(!in_array('UpdateClientDomain', array_column(array_slice($whmcs, $antes), 0), true), 'R30-03: domínio não é ativado');
Manager::table('tbldomains')->where('id', 78)->delete();
$clienteDoGancho = 2;
falha(fn() => Importacoes::retomar($api, 'dominio:novo.com'), 'não corresponde mais', 'R35-01: domínio mudou de cliente durante a gravação');
ok(isset(Importacoes::abertas()['dominio:novo.com']), 'R35-01: importação continua pendente');
$clienteDoGancho = null;
Manager::table('tbldomains')->where('id', 77)->update(['userid' => $f['novo.com']['cliente']]);
$vencimentoDoGancho = '2031-01-01';
falha(fn() => Importacoes::retomar($api, 'dominio:novo.com'), 'vencimento ficou "2031-01-01"', 'R34-03: outro gancho mudou o vencimento durante a gravação');
ok(isset(Importacoes::abertas()['dominio:novo.com']), 'R34-03: importação continua pendente');
$vencimentoDoGancho = null;
Manager::table('tbldomains')->where('id', 77)->update(['nextduedate' => Manager::table('tbldomains')->where('id', 77)->value('expirydate')]); // o que a mensagem manda fazer
ok(Importacoes::retomar($api, 'dominio:novo.com') === 77 && count(array_filter($whmcs, fn($x) => $x[0] === 'AddOrder')) === 1 && !Importacoes::abertas(), 'M04: retoma sem criar outro pedido');
Manager::table('tbldomains')->where('id', 77)->delete();
$falhaWhmcs = 'depois';
falha(fn() => $d->importar($f['novo.com'], 'pix'), 'conexão perdida', 'RC-09');
$falhaWhmcs = '';
Manager::table('tbldomains')->where('id', 77)->delete();
falha(fn() => $d->importar($f['novo.com'], 'pix'), 'parou antes', 'RC-09: criação incerta bloqueia novo pedido');
Importacoes::descartar('dominio:novo.com');
foreach (Rc::FAMILIAS as $fam => $_) $rotas["$fam/search.json"] = ['recsindb' => '0'];
$rotas['eelite/us/search.json'] = ['recsindb' => '1', '1' => ['orders.orderid' => '950', 'entity.description' => 'meu.com', 'entity.customerid' => '100', 'entity.currentstatus' => 'InActive']];
unset($rotas['cloudsites/linux/us/search.json']);
falha(fn() => $d->mover($d->donosDivergentes()['meu.com'], true), 'listar todos', 'RC-06: inventário incompleto bloqueia');
$rotas['cloudsites/linux/us/search.json'] = ['recsindb' => '0'];
$dv = $d->donosDivergentes();
ok(array_keys($dv) === ['meu.com'], 'dono divergente');
$rotas['products/move.json'] = ['status' => 'Success'];
ok($dv['meu.com']['produtos'] === [950 => 'Business Email (EUA)'], 'A04: lista o que vai junto');
falha(fn() => $d->mover($dv['meu.com'], false), 'Business Email', 'A04: exige confirmação');
Manager::table('tblhosting')->insert(['id' => 95, 'userid' => 1, 'domain' => 'meu.com']);
Manager::table(Pedidos::TABELA)->insert(['servico' => 95, 'cliente' => 1, 'pedido' => 950, 'familia' => 'eelite/us', 'customer' => 100, 'conta' => '1']);
falha(fn() => $d->mover($dv['meu.com'], true), 'Transfira antes o serviço #95', 'A04: serviço dependente bloqueia');
falha(fn() => $d->mover(['produtos' => []] + $dv['meu.com'], true), 'Transfira antes o serviço #95', 'R3-07: vínculo local do domínio bloqueia mesmo fora da lista');
ok($ultima('move') === null, 'A04: nada enviado antes da confirmação');
Manager::table('tblhosting')->where('id', 95)->update(['userid' => 2]);
Manager::table(Importacoes::TABELA)->insert(['chave' => 'pedido:951', 'tentativa' => 'a', 'dados' => json_encode(['o' => ['dominio' => 'meu.com']])]);
falha(fn() => $d->mover($dv['meu.com'], true), 'importação incompleta', 'R9-02');
Importacoes::descartar('pedido:951');
Manager::table('tbldomains')->where('id', 1)->update(['userid' => 1]);
falha(fn() => $d->mover($dv['meu.com'], true), 'mudou de cliente', 'R7-05');
ok($ultima('move') === null, 'R7-05: destino antigo não recebe os produtos');
Manager::table('tbldomains')->where('id', 1)->update(['userid' => 2]);
$rotas['eelite/us/search.json']['1']['orders.orderid'] = '952';
falha(fn() => $d->mover($dv['meu.com'], true), 'ou os produtos dele mudaram', 'R11-03: produto novo depois da lista');
$rotas['eelite/us/search.json']['1']['orders.orderid'] = '950';
$d->mover($dv['meu.com'], true);
ok($ultima('move')['existing-customer-id'] === '100' && $ultima('move')['new-customer-id'] === '200', 'move para o dono do WHMCS');
$m = Dominios::movimentos();
ok($m['meu.com']['destino'] == 200, 'R20-01: movimentação aceita fica registrada');
falha(fn() => $d->mover($dv['meu.com'], true), 'sendo movido', 'R20-01: não envia de novo antes de terminar');
$busca = $rotas['domains/search.json'];
$ped2 = fn($id, $c, $s) => ['orders.orderid' => "$id", 'entity.description' => 'meu.com', 'entity.customerid' => "$c", 'entity.currentstatus' => $s];
$rotas['domains/search.json'] = ['recsindb' => '2', '1' => $ped2(5, 200, 'Archived'), '2' => $ped2(17, 100, 'Active')];
ok($d->atual('meu.com')['pedido'] === 17, 'R25-04: pedido arquivado não é o atual');
falha(fn() => $d->semMovimento('meu.com'), 'sendo movido', 'R25-04: pedido antigo no destino não conclui a movimentação');
$rotas['domains/search.json'] = ['recsindb' => '1', '1' => $ped2(18, 200, 'Active')];
falha(fn() => $d->semMovimento('meu.com'), 'sendo movido', 'R25-04: outro pedido no destino não conclui a movimentação');
$rotas['domains/search.json'] = ['recsindb' => '2', '1' => $ped2(17, 100, 'Active'), '2' => $ped2(18, 200, 'Active')];
falha(fn() => $d->atual('meu.com'), 'mais de um pedido', 'R25-04: resultado ambíguo');
$rotas['domains/search.json'] = $busca;
$transf['c'] = 200;
$d->semMovimento('meu.com');
ok(!Dominios::movimentos(), 'R20-01: o registro sai quando o domínio chega ao destino');
$transf['c'] = 100;
$rotas['products/move.json'] = [400, '{"status":"ERROR","message":"recusado"}'];
falha(fn() => $d->mover($dv['meu.com'], true), 'recusado', 'R20-01');
ok(!Dominios::movimentos(), 'R20-01: recusa não deixa registro');
$pd = new Pedidos($api);
falha(fn() => $pd->reconciliarDono(Pedidos::vinculos()[95]), 'ainda não pertence', 'A04: vínculo só muda depois do pedido');
$donos[950] = 200;
$pd->reconciliarDono(Pedidos::vinculos()[95]);
ok(Pedidos::vinculo(95)->customer == 200 && Pedidos::vinculo(95)->cliente == 2, 'A04: vínculo reconciliado');
$velho = ['pedido' => 951] + Pedidos::vinculos()[95];
falha(fn() => Pedidos::desvincular($velho), 'Sem vínculo', 'R2-11: tela antiga não remove vínculo novo');
falha(fn() => $pd->reconciliarDono($velho), 'ainda não pertence', 'R2-05: pedido trocado não recebe dono');
$velho = Pedidos::vinculos()[95];
$contas = $velho['contas'];
Manager::table(Pedidos::TABELA)->where('servico', 95)->update(['contas' => 9]);
falha(fn() => Pedidos::desvincular($velho), 'o vínculo mudou', 'R16-03: contas alteradas depois da lista');
Manager::table(Pedidos::TABELA)->where('servico', 95)->update(['contas' => $contas]);
Pedidos::desvincular($velho);
$rotas['actions/search-current.json'] = ['recsindb' => '0'];
$transf['c'] = 300;
ok($d->concluirTransferencias() === [], 'A08: domínio de outro cliente não é ativado');
$t = $d->transferencias()->current();
ob_start();
seixastecrc_executar($api, 'rfa', ['itens' => [seixastecrc_marca((string) $t['pedido'], $t)]]);
ok(!$t['autorizavel'] && str_contains(ob_get_clean(), 'não está mais na lista') && $ultima('resend-rfa') === null, 'R13-04: autorização não é reenviada para pedido de outro cliente');
$transf = ['c' => 100, 'dt' => (string) (1790000000 - 60)];
ok($d->concluirTransferencias() === [], 'A08: pedido antigo não é ativado');
$transf['dt'] = '1790000000';
Manager::table('tbldomains')->insert(['id' => 3, 'userid' => 1, 'domain' => 'vem.com', 'registrar' => 'resellerclub', 'status' => 'Pending Transfer', 'orderid' => 2]);
$whmcs = [];
foreach (['Pending Transfer', 'Active'] as $st) {
    Manager::table('tbldomains')->where('id', 3)->update(['status' => $st]);
    ok($d->concluirTransferencias() === [] && !$whmcs && str_contains($d->transferencias(2)->current()['acao'], 'há outro cadastro'), "R29-01: outro cadastro $st do mesmo domínio");
}
Manager::table('tbldomains')->where('id', 3)->update(['status' => 'Cancelled']);
$rotas['actions/search-current.json'] = function () { Manager::table('tbldomains')->where('id', 3)->update(['status' => 'Active']); return ['recsindb' => '0']; };
ok($d->concluirTransferencias() === [] && !$whmcs, 'R29-01: outro cadastro ativado durante a consulta');
Manager::table('tbldomains')->where('id', 3)->delete();
$rotas['actions/search-current.json'] = ['recsindb' => '1', '1' => ['actionstatusdesc' => 'Aguardando']];
ok($d->concluirTransferencias() === [] && $d->transferencias()->current()['autorizavel'], 'RC-11: ação pendente impede ativação, mas não o reenvio');
$t = $d->transferencias()->current();
Manager::table('tbldomains')->where('id', 2)->update(['userid' => 2]);
falha(fn() => $d->reenviarAutorizacao($t), 'a transferência mudou', 'R28-04: dono local mudou depois da lista');
Manager::table('tbldomains')->where('id', 2)->update(['userid' => 1]);
$acoes = $rotas['actions/search-current.json'];
$rotas['actions/search-current.json'] = function () use ($acoes) { Manager::table('tbldomains')->where('id', 2)->update(['userid' => 2]); return $acoes; };
falha(fn() => $d->reenviarAutorizacao($t), 'a transferência mudou', 'R28-04: dono local mudou durante a releitura');
Manager::table('tbldomains')->where('id', 2)->update(['userid' => 1]);
$rotas['actions/search-current.json'] = $acoes;
ok($ultima('resend-rfa') === null, 'R28-04: nada enviado');
$rotas['domains/resend-rfa.json'] = [200, 'true'];
$d->reenviarAutorizacao($t);
ok($ultima('resend-rfa')['order-id'] === (string) $t['pedido'], 'R28-04: autorização reenviada');
$rotas['actions/search-current.json'] = ['recsindb' => '0'];
$t = $d->transferencias()->current();
ok($t['pronta'] && !$t['autorizavel'], 'R30-07: transferência concluída não oferece reenvio');
$nAntes = $conta('domains/resend-rfa.json');
falha(fn() => $d->reenviarAutorizacao($t), 'a transferência mudou', 'R30-07');
ok($conta('domains/resend-rfa.json') === $nAntes, 'R30-07: nada enviado');
$rotas['actions/search-current.json'] = [503, ''];
ok($d->concluirTransferencias() === [], 'RC-11: consulta com erro impede ativação');
$rotas['actions/search-current.json'] = ['recsindb' => '0'];
$rotas['actions/search-current.json'] = function () { Manager::table('tbldomains')->where('id', 2)->update(['status' => 'Cancelled']); return ['recsindb' => '0']; };
ok($d->concluirTransferencias() === [], 'R4-07: transferência cancelada durante a consulta não é ativada');
Manager::table('tbldomains')->where('id', 2)->update(['status' => 'Pending Transfer']);
$rotas['actions/search-current.json'] = ['recsindb' => '0'];
$lidas = 0;
$rotas['actions/search-current.json'] = function () use (&$lidas) { $lidas++; return ['recsindb' => '0']; };
Manager::table('tbldomains')->insert(['id' => 902, 'userid' => 1, 'domain' => 'vem.com', 'registrar' => 'resellerclub', 'status' => 'Pending Transfer', 'orderid' => Manager::table('tbldomains')->where('id', 2)->value('orderid')]);
$d->transferencias()->current();
ok($lidas === 1, 'R22-04: cada transferência é consultada só na hora de tratar a linha');
Manager::table('tbldomains')->where('id', 902)->delete();
$rotas['actions/search-current.json'] = ['recsindb' => '0'];
ok($d->concluirTransferencias() === ['vem.com'], 'transferência concluída');
$rotas['domains/raa/resend-verification.xml'] = [200, '<boolean>false</boolean>'];
falha(fn() => $d->reenviarRaa(1), 'recusou', 'reenvio recusado');

// ---- Ciclo de vida ----
Manager::table('tblhosting')->insert([['id' => 10, 'userid' => 1, 'packageid' => 500, 'domain' => 'novo.com', 'billingcycle' => 'Annually', 'domainstatus' => 'Pending'], ['id' => 11, 'userid' => 1, 'packageid' => 501, 'domain' => 'loja.com', 'billingcycle' => 'Annually', 'domainstatus' => 'Pending'], ['id' => 12, 'userid' => 1, 'packageid' => 500, 'domain' => 'x.com', 'billingcycle' => 'One Time', 'domainstatus' => 'Pending']]);
// O WHMCS monta os parâmetros a partir do cadastro: aqui o cadastro é ajustado aos parâmetros antes de cada chamada.
Manager::table('tblproductconfigoptions')->insert([['id' => 901, 'gid' => 90, 'optionname' => 'contas|x'], ['id' => 902, 'gid' => 91, 'optionname' => 'cpu|x'], ['id' => 903, 'gid' => 91, 'optionname' => 'ram|x']]);
$ped = new class($api) extends Pedidos {
    public bool $sinc = true;
    private function cadastro(array $p): void {
        if (!$this->sinc) return;
        $q = Manager::table('tblproducts')->where('configoption1', $p['configoption1'])->where('configoption2', $p['configoption2']);
        $id = $q->value('id') ?? 600 + Manager::table('tblproducts')->count();
        $q->exists() || Manager::table('tblproducts')->insert(['id' => $id, 'servertype' => 'seixastecrc', 'configoption1' => $p['configoption1'], 'configoption2' => $p['configoption2'], 'configoption3' => $p['configoption3']]);
        Manager::table('tblhosting')->where('id', $p['serviceid'])->update(['packageid' => $id]);
        Manager::table('tblhostingconfigoptions')->where('relid', $p['serviceid'])->delete();
        foreach ([90, 91] as $gid) Manager::table('tblproductconfiglinks')->updateOrInsert(['gid' => $gid, 'pid' => $id]);
        foreach (['contas' => 901, 'cpu' => 902, 'ram' => 903] as $nAntes => $c) if (!empty($p['configoptions'][$nAntes])) Manager::table('tblhostingconfigoptions')->insert(['relid' => $p['serviceid'], 'configid' => $c, 'qty' => $p['configoptions'][$nAntes]]);
    }
    public function criar(array $p): void { $this->cadastro($p); parent::criar($p); }
    public function alterar(array $p): void { $this->cadastro($p); parent::alterar($p); }
    public function renovar(array $p): void { $this->cadastro($p); parent::renovar($p); }
    public function suspender(array $p): void { $this->cadastro($p); parent::suspender($p); }
    public function reativar(array $p): void { $this->cadastro($p); parent::reativar($p); }
    public function encerrar(array $p): void { $this->cadastro($p); parent::encerrar($p); }
    public function trocarSenha(array $p): void { $this->cadastro($p); parent::trocarSenha($p); }
    public function detalhes(array $p): array { $this->cadastro($p); return parent::detalhes($p); }
    public function dns(array $p): array { $this->cadastro($p); return parent::dns($p); }
    public function entrar(array $p, string $ip): string { $this->cadastro($p); return parent::entrar($p, $ip); }
};
$pend = fn() => (string) array_key_first(Pedidos::pendentes());
$sv = fn($id, $dom, $fam, $plano = '', $op = []) => ['serviceid' => $id, 'userid' => 1, 'domain' => $dom, 'configoption1' => $fam, 'configoption2' => $plano, 'configoption3' => '2', 'configoptions' => $op, 'password' => 'Senha#Nova1'];
$e = $sv(10, 'novo.com', 'eelite/us', '', ['contas' => 3]);
falha(fn() => $ped->renovar($e), 'sem vínculo', 'renovar sem vínculo');
falha(fn() => $ped->criar($sv(10, 'não vale', 'eelite/us')), 'domínio válido', 'domínio inválido');
falha(fn() => $ped->criar($sv(12, 'x.com', 'eelite/us')), 'Ciclo', 'ciclo inválido');
falha(fn() => $ped->criar($e), 'rota', 'recusa definitiva');
ok(Manager::table(Pedidos::TABELA)->count() === 0, 'recusa libera nova tentativa');
Manager::table('tblhosting')->where('id', 10)->update(['userid' => 2]);
$total = count($chamadas);
falha(fn() => $ped->criar($e), 'Nada foi enviado', 'R4-04');
ok(count($chamadas) === $total, 'R4-04: parâmetros antigos não chegam à API');
Manager::table('tblhosting')->where('id', 10)->update(['userid' => 1]);
$rotas['eelite/us/add.json'] = [504, '<html></html>'];
falha(fn() => $ped->criar($e), '504', 'resposta incerta');
$total = count($chamadas);
falha(fn() => $ped->criar($e), 'sem confirmação', 'incerta bloqueia segunda compra');
ok(!in_array('eelite/us/add.json', array_column(array_slice($chamadas, $total), 1), true), 'sem segunda chamada de compra');
$rotas['eelite/us/search.json'] = ['recsindb' => '1', '1' => ['orders.orderid' => '900', 'entity.description' => 'novo.com', 'entity.customerid' => '100', 'entity.currentstatus' => 'Active']];
falha(fn() => $ped->resolver($pend(), false), '900 existe', 'M03: compra que aconteceu não é liberada');
$rotas['eelite/us/search.json'] = false;
falha(fn() => $ped->resolver($pend(), false), 'Pesquisa sem', 'M03: pesquisa com erro não libera');
$rotas['eelite/us/search.json'] = ['recsindb' => '0'];
$ped->resolver($pend(), false);
ok(!Pedidos::pendentes(), 'M03: compra que não aconteceu é liberada');
$rotas['eelite/us/add.json'] = ['entityid' => '900', 'actionstatus' => 'Pending'];
$situacoes[900] = 'InActive';
falha(fn() => $ped->criar($e), 'não confirmou', 'RC-01: contratação pendente não é concluída');
ok(Pedidos::pendentes()[$pend()]['tipo'] === 'criar', 'RC-01: reserva mantida');
unset($situacoes[900]);
$ocupada = true;
falha(fn() => $ped->resolver($pend(), false), 'em andamento', 'R2-03: operação em envio não é resolvida');
$ocupada = false;
$ped->resolver($pend(), false);
// Contratação sem confirmação: só o pedido informado na resposta (entityid) pode ser concluído. A situação intermediária real é desconhecida; esta é inventada.
$novoPedido = fn(array $x = []) => $x + ['orders.orderid' => '900', 'entity.description' => 'NOVO.com', 'entity.customerid' => '100', 'entity.currentstatus' => 'Active'];
$lista = fn(array ...$x) => ['recsindb' => (string) count($x)] + ($x ? array_combine(range(1, count($x)), $x) : []);
$ausente = [200, '{"recsindb":"0"}'];
$incerta = ['entityid' => '902', 'eaqid' => '77', 'actionstatus' => 'inventada', 'actionstatusdesc' => 'MARCADOR_PRIVADO'];
$nomes[902] = 'NOVO.com';
Manager::table('tblinvoiceitems')->insert(['id' => 99, 'invoiceid' => 99, 'type' => 'Hosting', 'relid' => 10]);
Manager::table('tblinvoices')->insert(['id' => 99, 'status' => 'Paid']);
Pedidos::registrarFatura(99);
$usada = fn() => (int) Manager::table(Pedidos::FATURAS)->where('item', 99)->value('usada');
// $vistas: o que a consulta do 902 mostra em cada espera (a última se repete). $externos: a lista do domínio depois do envio.
$tentar = function (array $vistas, ?array $externos = null, ?array $antes = null) use (&$rotas, &$situacoes, &$aoEsperar, &$esperas, &$log, $lista, $novoPedido, $conta, $ped, $e) {
    [$rotas['eelite/us/search.json'], $esperas, $log, $compras] = [$antes ?? $lista(), [], [], $conta('eelite/us/add.json')];
    $enviada = $rotas['eelite/us/add.json'];
    // O pedido externo 900 aparece no instante do envio, antes da primeira consulta.
    $rotas['eelite/us/add.json'] = function () use (&$rotas, $enviada, $externos, $lista, $novoPedido) { $rotas['eelite/us/search.json'] = $externos ?? $lista($novoPedido()); return $enviada; };
    $aoEsperar = function () use (&$situacoes, &$esperas, $vistas) { $situacoes[902] = $vistas[min(count($esperas), count($vistas)) - 1]; };
    try { $ped->criar($e); $erro = ''; } catch (RuntimeException $x) { $erro = $x->getMessage(); }
    $aoEsperar = null;
    unset($situacoes[902]);
    $rotas['eelite/us/add.json'] = $enviada;
    ok($conta('eelite/us/add.json') === $compras + 1, 'incerta: uma compra só');
    ok(!str_contains($erro . implode("\n", preg_grep('/^SeixasTec/', $log)), 'MARCADOR'), 'incerta: texto da API fora do log e da exceção');
    return $erro;
};
$pendente = function (string $nome) use (&$rotas, $lista, $conta, $ped, $e, $pend, $usada) {
    $op = Pedidos::pendentes()[$pend()];
    ok($op['tipo'] === 'criar' && Manager::table(Pedidos::TABELA)->where('servico', 10)->value('pedido') === null && $usada() === 0, "incerta, $nome: pendente, sem vínculo e com a fatura livre");
    $total = $conta('eelite/us/add.json');
    falha(fn() => $ped->criar($e), 'sem confirmação', "incerta, $nome: repetição bloqueada");
    ok($conta('eelite/us/add.json') === $total, "incerta, $nome: nada recomprado");
    $rotas['eelite/us/search.json'] = $lista();
    $ped->resolver($pend(), false);
};
$concluida = function (string $nome) use ($usada) {
    $v = Pedidos::vinculo(10);
    ok($v->pedido == 902 && $v->contas == 5 && $v->customer == 100 && !Pedidos::pendentes() && $usada() === 1, "incerta, $nome: vincula o 902 e consome a fatura");
    Manager::table(Pedidos::TABELA)->where('servico', 10)->delete();
    Manager::table(Pedidos::FATURAS)->where('item', 99)->update(['usada' => 0]);
};
$rotas['eelite/us/add.json'] = $incerta;
$dois = $lista($novoPedido(), $novoPedido(['orders.orderid' => '902']));
foreach (['externo antes da compra' => [[$ausente, 'Active'], null, [2, 3]], 'externo ao mesmo tempo' => [['Active'], $dois, [2]], 'demora até a terceira consulta' => [[$ausente, 'InActive', 'Active'], $dois, [2, 3, 5]]] as $nome => [$vistas, $externos, $tempos]) {
    ok($tentar($vistas, $externos) === '' && $esperas === $tempos, "incerta, $nome: conclui");
    ok(str_contains(implode("\n", $log), 'Campos recebidos: entityid, eaqid, actionstatus, actionstatusdesc. Pedido informado na resposta: 902.'), "incerta, $nome: diagnóstico no log");
    $concluida($nome);
}
$marcador = [500, '{"status":"ERROR","message":"MARCADOR_PRIVADO"}'];
foreach (['só o externo aparece' => [[$ausente], 3], 'ainda inativo' => [['InActive'], 3], 'excluído' => [['Deleted'], 3], 'consulta com 500' => [[$marcador], 1], 'consulta recusada' => [[[403, $marcador[1]]], 1], 'pesquisa inválida' => [[[200, 'false']], 1]] as $nome => [$vistas, $consultas]) {
    ok(str_contains($tentar($vistas), 'Pedido informado na resposta: 902.') && count($esperas) === $consultas, "incerta, $nome: não conclui");
    if ($consultas === 1 && $vistas[0][0] !== 200) ok(str_contains(implode("\n", $log), "não concluiu. HTTP {$vistas[0][0]}. Campos recebidos: status, message. A pendência"), "incerta, $nome: diagnóstico da consulta");
    $pendente($nome);
}
$nomes[902] = 'x.novo.com';
ok($tentar(['Active']) !== '', 'incerta, outro domínio: não conclui');
$pendente('outro domínio');
$nomes[902] = 'NOVO.com';
$donos[902] = 200;
ok($tentar(['Active']) !== '', 'incerta, outro customer: não conclui');
$pendente('outro customer');
unset($donos[902]);
Manager::table(Pedidos::TABELA)->insert(['servico' => 12, 'cliente' => 1, 'pedido' => 902, 'familia' => 'eelite/us', 'customer' => 100, 'plano' => '', 'contas' => 1, 'conta' => '1']);
ok($tentar(['Active']) !== '', 'incerta, já vinculado: não conclui');
$pendente('já vinculado');
Manager::table(Pedidos::TABELA)->where('servico', 12)->delete();
ok($tentar(['Active'], null, $lista($novoPedido(['orders.orderid' => '902', 'entity.currentstatus' => 'Deleted']))) !== '', 'incerta, pedido da lista anterior ao envio: não conclui');
$pendente('pedido da lista anterior ao envio');
// Sem entityid válido em resposta 2xx legível, nem se consulta: o pedido novo visível pode ser de outra compra.
foreach (['504' => [504, ''], 'erro 500 com entityid' => [500, '{"status":"ERROR","message":"MARCADOR_PRIVADO","entityid":"902"}'], '502 com entityid' => [502, '{"entityid":"902"}'], 'corpo ilegível' => [200, '{"entityid":"902"'],
    'campo ausente' => ['actionstatus' => 'inventada'], 'sucesso sem o pedido' => ['actionstatus' => 'Success'], 'número solto' => [200, '902'], 'só no texto' => ['actionstatus' => 'inventada', 'actionstatusdesc' => 'entityid 902'],
    'entityid zero' => ['entityid' => '0'] + $incerta, 'entityid com texto' => ['entityid' => '902x'] + $incerta, 'entityid em lista' => ['entityid' => ['902']] + $incerta] as $nome => $rotas['eelite/us/add.json']) {
    $erro = $tentar(['Active'], $lista($novoPedido(['orders.orderid' => '902'])));
    ok($erro !== '' && !str_contains($erro, 'Pedido informado') && $esperas === [], "incerta, $nome: não procura candidatos");
    $pendente($nome);
}
// Recusa explícita com entityid: nada pendente, nada consultado.
foreach ([[400, '{"status":"ERROR","message":"recusada","entityid":"902"}'], ['actionstatus' => 'Failed', 'actionstatusdesc' => 'recusada', 'entityid' => '902']] as $rotas['eelite/us/add.json']) {
    [$rotas['eelite/us/search.json'], $esperas] = [$lista(), []];
    falha(fn() => $ped->criar($e), 'recusada', 'recusa com entityid');
    ok(!$esperas && !Pedidos::pendentes() && !Manager::table(Pedidos::TABELA)->where('servico', 10)->exists() && $usada() === 0, 'recusa com entityid: nada vinculado nem consumido');
}
// Pedido aberto que só surge na última consulta antes do envio: a compra nem sai.
$vez = 0;
$compras = $conta('eelite/us/add.json');
$rotas['eelite/us/search.json'] = function () use (&$vez, $lista, $novoPedido) { return ++$vez === 1 ? $lista() : $lista($novoPedido()); };
falha(fn() => $ped->criar($e), 'já tem na ResellerClub o pedido 900', 'pedido aberto na última consulta');
ok($vez === 2 && $conta('eelite/us/add.json') === $compras && !Pedidos::pendentes(), 'pedido aberto na última consulta: nada enviado nem reservado');
unset($nomes[902]);
foreach (['tblinvoiceitems' => 'id', 'tblinvoices' => 'id', Pedidos::FATURAS => 'item'] as $tabela => $campo) Manager::table($tabela)->where($campo, 99)->delete();
$esperas = [];
$rotas['eelite/us/search.json'] = $lista();
$rotas['eelite/us/add.json'] = [400, '{"status":"ERROR","message":"recusada"}'];
falha(fn() => $ped->criar($e), 'recusada', 'recusa explícita');
ok(!$esperas && !Pedidos::pendentes(), 'recusa explícita não espera nem deixa pendência');
$rotas['eelite/us/add.json'] = ['entityid' => '900', 'actionstatus' => 'Success'];
Manager::table('tblinvoiceitems')->insert(['id' => 100, 'invoiceid' => 100, 'type' => 'Hosting', 'relid' => 10]);
Manager::table('tblinvoices')->insert(['id' => 100, 'status' => 'Paid']);
falha(fn() => $ped->criar($e), 'fatura #100 não foi registrado', 'R13-01: período desconhecido não usa o ciclo atual');
Manager::table('tblproducts')->where('id', 500)->update(['proratabilling' => 1]);
Pedidos::registrarFatura(100);
Manager::table('tblproducts')->where('id', 500)->update(['proratabilling' => 0]);
falha(fn() => $ped->criar($e), 'fatura #100 é proporcional', 'R14-02: desligar a opção não torna a fatura integral');
Manager::table(Pedidos::FATURAS)->where('item', 100)->delete();
Pedidos::registrarFatura(100);
$rotas['eelite/us/search.json'] = function () { Manager::table('tblproducts')->where('id', 500)->update(['proratabilling' => 1]); return ['recsindb' => '0']; };
$total = count(array_filter($chamadas, fn($x) => $x[1] === 'eelite/us/add.json'));
falha(fn() => $ped->criar($e), 'proporcional', 'R13-06: cobrança proporcional ligada durante a contratação');
ok(!Pedidos::pendentes() && count(array_filter($chamadas, fn($x) => $x[1] === 'eelite/us/add.json')) === $total, 'R13-06: nada comprado nem reservado');
$rotas['eelite/us/search.json'] = ['recsindb' => '0'];
Manager::table('tblproducts')->where('id', 500)->update(['proratabilling' => 0]);
Manager::statement('create trigger t before update on ' . Pedidos::FATURAS . " begin select raise(abort, 'queda'); end");
falha(fn() => $ped->criar($e), 'queda', 'RC-02');
ok(count(Pedidos::pendentes()) === 1, 'RC-02: falha ao consumir a fatura mantém a pendência');
Manager::statement('drop trigger t');
$outro = ['pedido' => 990, 'cliente' => 1, 'familia' => 'eelite/us', 'customer' => 100, 'dominio' => 'b.com', 'servicos' => [10], 'status' => 'Active', 'produtos' => []];
$certo = ['pedido' => 900, 'dominio' => 'novo.com', 'servicos' => [12], 'produtos' => [500 => 'x']] + $outro;
falha(fn() => $ped->vincular($certo, 's:12', 2, 'pix', ''), 'contratação sem confirmação no serviço #10', 'R5-03: pedido da contratação não vai para outro serviço');
falha(fn() => $ped->vincular($certo, 'p:500', 2, 'pix', 'Annually'), 'contratação sem confirmação no serviço #10', 'R5-03: nem para um serviço novo');
falha(fn() => $ped->vincular($outro, 's:10', 5, 'pix', ''), 'mudou de cliente, domínio', 'R2-04: contratação pendente não é trocada por outro domínio');
Manager::table('tblinvoiceitems')->insert(['id' => 101, 'invoiceid' => 101, 'type' => 'Hosting', 'relid' => 10]);
Manager::table('tblinvoices')->insert(['id' => 101, 'status' => 'Unpaid']);
$ped->resolver($pend(), false);
Pedidos::registrarFatura(101);
Manager::table('tblproducts')->where('id', 500)->update(['proratabilling' => 1]);
falha(fn() => $ped->criar($e), 'proporcional', 'R12-02');
Manager::table('tblproducts')->where('id', 500)->update(['proratabilling' => 0]);
Manager::table('tblinvoices')->where('id', 100)->update(['status' => 'Unpaid']);
falha(fn() => $ped->criar($e), 'nenhuma paga: #100, #101', 'R12-01: sem fatura paga e com dúvida não contrata');
Manager::table('tblinvoices')->whereIn('id', [100, 101])->update(['status' => 'Refunded']);
$anotadas = Manager::table(Pedidos::FATURAS)->get()->map(fn($x) => (array) $x)->all();
Manager::table(Pedidos::FATURAS)->delete();
falha(fn() => $ped->criar($e), 'canceladas ou estornadas', 'R18-01: cobrança estornada não contrata pelo ciclo atual');
Manager::table(Pedidos::FATURAS)->insert($anotadas);
Manager::table('tblinvoices')->where('id', 100)->update(['status' => 'Cancelled']);
Manager::table('tblinvoices')->where('id', 101)->update(['status' => 'Draft']);
$mes = Manager::table(Pedidos::FATURAS)->where('item', 101)->first();
Manager::table(Pedidos::FATURAS)->where('item', 101)->delete();
falha(fn() => $ped->criar($e), 'rascunho ainda não publicado', 'R17-01: cobrança em rascunho não fica para renovar depois');
ok(in_array('101 (não paga)', Pedidos::cobrancas(10)), 'R17-01: rascunho entra na classificação ao vincular');
Manager::table(Pedidos::FATURAS)->insert((array) $mes);
Manager::table('tblinvoices')->whereIn('id', [100, 101])->update(['status' => 'Unpaid']);
$periodo = function ($meses) use ($ped, $e, $pend, $ultima, &$rotas) {
    $rotas['eelite/us/add.json'] = [504, ''];
    falha(fn() => $ped->criar($e), '504', 'R12-01');
    ok($ultima('eelite/us/add')['months'] === $meses && Pedidos::pendentes()[$pend()]['faturas'] === [101], 'R12-01: vale o item pago, com o período dele');
    $ped->resolver($pend(), false);
    $rotas['eelite/us/add.json'] = ['entityid' => '900', 'actionstatus' => 'Success'];
};
Manager::table('tblinvoices')->where('id', 101)->update(['status' => 'Paid']);
Manager::table(Pedidos::FATURAS)->where('item', 101)->update(['meses' => 1]);
$periodo('1');
Manager::table(Pedidos::FATURAS)->where('item', 101)->update(['meses' => 12]);
Manager::table('tblinvoices')->where('id', 101)->update(['status' => 'Unpaid']);
Manager::table('tblinvoices')->where('id', 100)->update(['status' => 'Paid']);
$ped->criar($e);
$a = $ultima('eelite/us/add');
ok($a['no-of-accounts'] === '5' && $a['months'] === '12' && $a['auto-renew'] === 'false' && $a['invoice-option'] === 'NoInvoice' && $a['customer-id'] === '100', 'contratação de e-mail');
$nomes[900] = 'antigo.com';
falha(fn() => $ped->criar($e), 'é de "antigo.com"', 'R5-07: pedido de outro domínio não passa por concluído');
$nomes[900] = 'novo.com';
$compras = count(array_filter($chamadas, fn($x) => $x[1] === 'eelite/us/add.json'));
falha(fn() => $ped->criar(['configoptions' => ['contas' => 9]] + $e), 'já vinculado', 'R4-10: contas diferentes não passam por concluídas');
Manager::table('tblinvoices')->insert([['id' => 102, 'status' => 'Unpaid'], ['id' => 103, 'status' => 'Unpaid']]);
Manager::table('tblinvoiceitems')->insert([['id' => 102, 'invoiceid' => 102, 'type' => 'Hosting', 'relid' => 10], ['id' => 103, 'invoiceid' => 103, 'type' => 'Hosting', 'relid' => 10]]);
$ped->criar($e); // R13-05: a repetição não olha faturas
$vez = 0;
$aoBuscar = function () use (&$vez, &$donos) { if (++$vez === 2) $donos[900] = 300; };
falha(fn() => $ped->criar($e), 'já vinculado', 'R16-06: dono trocado entre as consultas');
$aoBuscar = null;
unset($donos[900]);
Manager::table('tblinvoiceitems')->whereIn('id', [102, 103])->delete();
Manager::table('tblhosting')->where('id', 10)->update(['domainstatus' => 'Active']);
falha(fn() => $ped->criar($e), 'já vinculado', 'não contrata duas vezes');
ok(count(array_filter($chamadas, fn($x) => $x[1] === 'eelite/us/add.json')) === $compras, 'R4-10: repetir a contratação concluída não compra de novo');
$rotas['orders/suspend.json'] = ['status' => 'Success'];
$donos[900] = 300;
$total = count($chamadas);
foreach (['suspender', 'reativar', 'encerrar'] as $x) falha(fn() => $ped->$x($e), 'não está mais na conta', "R4-03: $x");
falha(fn() => $ped->entrar($e, '1.2.3.4'), 'não está mais na conta', 'R5-01: SSO');
falha(fn() => $ped->dns($e), 'não está mais na conta', 'R4-03: DNS');
falha(fn() => $ped->detalhes($e), 'não está mais na conta', 'R4-03: detalhes');
ok(!array_filter(array_slice($chamadas, $total), fn($x) => $x[0] === 'POST'), 'R4-03: nada enviado');
unset($donos[900]);
foreach (['renew', 'add-email-account', 'delete-email-account', 'delete'] as $x) $rotas["eelite/us/$x.json"] = ['actionstatus' => 'Success'];
$fatura = function ($id, $status = 'Paid', $servico = 10) { Manager::table('tblinvoices')->insert(['id' => $id, 'status' => $status]); Manager::table('tblinvoiceitems')->insert(['id' => $id, 'invoiceid' => $id, 'type' => 'Hosting', 'relid' => $servico]); $GLOBALS['hooks']['InvoiceCreation'](['invoiceid' => $id]); };
$fim = 1800000000;
$rotas['eelite/us/details.json'] = function () use (&$fim) { return ['endtime' => (string) $fim, 'currentstatus' => 'Active']; };
falha(fn() => $ped->renovar($e), 'Nenhuma fatura paga', 'C01: sem fatura paga não renova');
ok(Manager::table(Pedidos::FATURAS)->where('usada', 1)->pluck('item')->all() == [100], 'R2-02: só a fatura da contratação é consumida');
Manager::table('tblinvoices')->where('id', 101)->update(['status' => 'Cancelled']);
Manager::table('tblhosting')->where('id', 10)->update(['billingcycle' => 'Monthly']);
$fatura(1);
Manager::table('tblhosting')->where('id', 10)->update(['billingcycle' => 'Annually']);
Manager::table(Pedidos::FATURAS)->where('item', 1)->update(['meses' => null]);
falha(fn() => $ped->renovar($e), 'não foi registrado', 'R3-02: período desconhecido não compra');
Manager::table(Pedidos::FATURAS)->where('item', 1)->update(['meses' => 1]);
$fim = 0;
falha(fn() => $ped->renovar($e), 'não informou o vencimento', 'R24-02: vencimento zero não inicia renovação');
ok($conta('eelite/us/renew.json') === 0 && !Pedidos::pendentes(), 'R24-02: nada enviado nem reservado');
$fim = 1800000000;
Manager::table('tblproducts')->where('id', 500)->update(['configoption2' => '']);
Manager::table(Pedidos::TABELA)->where('servico', 10)->update(['plano' => 'antigo']);
$ped->renovar($e);
Manager::table(Pedidos::TABELA)->where('servico', 10)->update(['plano' => '']);
ok($ultima('eelite/us/renew')['months'] === '1', 'R3-02: renova o período cobrado, não o ciclo atual');
ok($ultima('eelite/us/renew')['order-id'] === '900', 'renovação');
falha(fn() => $ped->renovar($e), 'Nenhuma fatura paga', 'C01: a mesma fatura não renova duas vezes');
ok($conta('eelite/us/renew.json') === 1, 'C01: uma compra por fatura');
$rotas['orders/suspend.json'] = ['status' => 'Success'];
$fatura(2);
$rotas['eelite/us/renew.json'] = [504, '<html></html>'];
falha(fn() => $ped->renovar($e), '504', 'C01: resposta perdida');
falha(fn() => $ped->renovar($e), 'sem confirmação', 'C01: incerta bloqueia nova renovação');
falha(fn() => $ped->suspender($e), 'sem confirmação', 'R2-10: pendência bloqueia suspensão');
falha(fn() => $ped->reativar($e), 'sem confirmação', 'R2-10: pendência bloqueia reativação');
falha(fn() => $ped->trocarSenha($e), 'sem confirmação', 'R2-10: pendência bloqueia senha');
$fim += 31536000;
$donos[900] = 300;
falha(fn() => $ped->renovar($e), 'não está mais na conta', 'R5-04');
ok(count(Pedidos::pendentes()) === 1 && !Manager::table(Pedidos::FATURAS)->where('item', 2)->value('usada'), 'R5-04: fatura não é gasta com pedido transferido');
unset($donos[900]);
falha(fn() => $ped->resolver($pend(), false), 'já avançou', 'renovação executada não é liberada');
$antiga = $pend();
$ped->renovar($e);
ok($conta('eelite/us/renew.json') === 2 && !Pedidos::pendentes(), 'C01: vencimento avançado encerra a pendência sem nova compra');
$fatura(4);
$detalhe = $rotas['eelite/us/details.json'];
$rotas['eelite/us/details.json'] = function () use (&$fim) { Manager::table('tblinvoices')->where('id', 4)->update(['status' => 'Refunded']); return ['endtime' => (string) $fim]; };
$total = $conta('eelite/us/renew.json');
falha(fn() => $ped->renovar($e), 'a fatura mudou', 'R5-09');
ok($conta('eelite/us/renew.json') === $total, 'R5-09: fatura estornada durante a consulta não compra');
$rotas['eelite/us/details.json'] = $detalhe;
$fatura(3);
$rotas['eelite/us/renew.json'] = ['actionstatus' => 'Pending'];
falha(fn() => $ped->renovar($e), 'não confirmou', 'A01: situação pendente não é sucesso');
$ped->resolver($pend(), true);
$ap = fn() => $ped->alterar(['configoptions' => ['contas' => 4]] + $e);
$rotas['eelite/us/add-email-account.json'] = [504, ''];
falha($ap, '504', 'A06: resposta perdida ao aumentar contas');
falha($ap, 'sem confirmação', 'A06: repetição bloqueada');
ok($conta('eelite/us/add-email-account.json') === 1, 'A06: sem segunda compra');
falha(fn() => $ped->alterar($e), 'sem confirmação', 'R5-08: pendência não vira sucesso sem envio');
falha(fn() => $ped->resolver($antiga, false), 'não está mais pendente', 'RC-05: tela antiga não libera a operação nova');
ok(count(Pedidos::pendentes()) === 1, 'RC-05: proteção mantida');
$ped->resolver($pend(), true);
ok(Pedidos::vinculo(10)->contas == 6, 'A06: confirmação atualiza as contas');
$velho = Pedidos::vinculo(10);
Manager::table(Pedidos::TABELA)->where('servico', 10)->update(['contas' => 5]);
$rotas['eelite/us/add-email-account.json'] = ['actionstatus' => 'Success'];
falha(fn() => (new ReflectionMethod($ped, 'operar'))->invoke($ped, $e, $velho, 'contas', ['alvo' => 7], 'eelite/us/add-email-account.json', []), 'sem confirmação', 'A06: leitura desatualizada não envia');
$velho = Pedidos::vinculo(10);
$nomes[901] = 'novo.com';
Manager::table(Pedidos::TABELA)->where('servico', 10)->update(['pedido' => 901]);
falha(fn() => (new ReflectionMethod($ped, 'operar'))->invoke($ped, $e, $velho, 'encerrar', [], 'eelite/us/delete.json', []), 'sem confirmação', 'RC-08: pedido trocado não é operado');
$nomes[901] = 'loja.com';
Manager::table(Pedidos::TABELA)->where('servico', 10)->update(['pedido' => 900]);
$ped->alterar(['configoptions' => ['contas' => 1]] + $e);
ok($ultima('delete-email-account')['no-of-accounts'] === '2', 'reduz contas');
$ped->alterar(['configoptions' => ['contas' => 6]] + $e);
ok($ultima('add-email-account')['no-of-accounts'] === '5', 'aumenta contas');
$ped->sinc = false;
$total = count(array_filter($chamadas, fn($x) => $x[0] === 'POST'));
falha(fn() => $ped->alterar(['configoptions' => ['contas' => 1]] + $e), 'mudaram', 'R5-06: quantidade antiga não apaga contas');
foreach (['suspender', 'reativar', 'encerrar', 'trocarSenha', 'renovar', 'alterar'] as $x) falha(fn() => $ped->$x(['userid' => 2, 'configoptions' => ['contas' => 6]] + $e), 'mudaram', "R5-05: $x");
ok(count(array_filter($chamadas, fn($x) => $x[0] === 'POST')) === $total, 'R5-05 e R5-06: nada enviado');
foreach (['entrar', 'detalhes', 'dns'] as $x) falha(fn() => $ped->$x(['userid' => 2, 'configoptions' => ['contas' => 6]] + $e, '1.1.1.1'), 'mudaram', "R6-01: $x com cliente anterior");
foreach (['encerrar', 'renovar', 'suspender', 'reativar', 'trocarSenha'] as $x) falha(fn() => $ped->$x(['domain' => 'antigo.com', 'configoptions' => ['contas' => 6]] + $e), 'mudaram', "R6-02: $x com domínio anterior");
falha(fn() => $ped->encerrar(['pid' => 999, 'configoptions' => ['contas' => 6]] + $e), 'mudaram', 'R6-02: produto anterior');
$velho = $nomes[900];
$nomes[900] = 'antigo.com';
$total = $conta('eelite/us/delete.json');
falha(fn() => $ped->encerrar(['configoptions' => ['contas' => 6]] + $e), 'é de "antigo.com"', 'R8-06: domínio alterado no WHMCS');
ok($conta('eelite/us/delete.json') === $total, 'R8-06: pedido do domínio antigo não é excluído');
$nomes[900] = $velho;
$fatura(60);
Manager::table('tblinvoices')->where('id', 60)->update(['userid' => 2]);
falha(fn() => $ped->renovar(['configoptions' => ['contas' => 6]] + $e), 'Nenhuma fatura paga', 'R8-01: fatura do dono anterior não renova');
Manager::table('tblinvoices')->where('id', 60)->delete();
Manager::table('tblhosting')->where('id', 10)->update(['domainstatus' => 'Cancelled']);
Manager::table('tblhostingconfigoptions')->where('relid', 10)->update(['qty' => 7]);
$total = $conta('eelite/us/add-email-account.json');
falha(fn() => $ped->alterar(['configoptions' => ['contas' => 7]] + $e), '"Cancelled"', 'R8-05: serviço cancelado não compra contas');
ok($conta('eelite/us/add-email-account.json') === $total, 'R8-05: nada enviado');
Manager::table('tblhostingconfigoptions')->where('relid', 10)->update(['qty' => 6]);
Manager::table('tblhosting')->where('id', 10)->update(['domainstatus' => 'Active']);
$itens = fn() => Manager::table('tblinvoiceitems')->whereIn('id', [61, 62]);
$ciclo = fn($c) => Manager::table('tblhosting')->where('id', 10)->update(['billingcycle' => $c]);
$fatura(61);
$ciclo('Monthly');
$fatura(62);
$itens()->update(['invoiceid' => 62]);
$e6 = ['configoptions' => ['contas' => 6]] + $e;
$total = $conta('eelite/us/renew.json');
$rotas['eelite/us/renew.json'] = ['actionstatus' => 'Success'];
$ped->renovar($e6);
ok($ultima('eelite/us/renew')['months'] === '12', 'R10-02: faturas juntas renovam o período do primeiro item');
$itens()->update(['invoiceid' => 63]);
Manager::table('tblinvoices')->insert(['id' => 63, 'status' => 'Paid']);
Manager::table(Pedidos::FATURAS)->where('item', 62)->update(['meses' => null]);
falha(fn() => $ped->renovar($e6), 'fatura #63', 'R11-05: a mensagem mostra a fatura, não o item');
Manager::table(Pedidos::FATURAS)->where('item', 62)->update(['meses' => 1]);
$hooks['InvoiceCreation'](['invoiceid' => 63]);
$ped->renovar($e6);
ok($ultima('eelite/us/renew')['months'] === '1' && $conta('eelite/us/renew.json') === $total + 2, 'R10-02: e depois o do segundo');
falha(fn() => $ped->renovar($e6), 'Nenhuma fatura paga', 'R10-01: item usado continua usado em outra fatura');
$ciclo('Annually');
$itens()->delete();
$consultas = 0;
$aoBuscar = function () use (&$consultas) { if (++$consultas === 2) Manager::table('tblhostingconfigoptions')->where('relid', 10)->update(['qty' => 9]); };
Manager::table('tblhostingconfigoptions')->where('relid', 10)->update(['qty' => 1]);
$total = $conta('eelite/us/delete-email-account.json');
falha(fn() => $ped->alterar(['configoptions' => ['contas' => 1]] + $e), 'mudaram', 'R7-01');
ok($consultas === 2 && $conta('eelite/us/delete-email-account.json') === $total && !Pedidos::pendentes(), 'R7-01: opção alterada durante a última consulta não remove contas');
$aoBuscar = fn() => Manager::table('tblhosting')->where('id', 10)->update(['userid' => 2]);
$total = $conta('orders/suspend.json');
Manager::table('tblhostingconfigoptions')->where('relid', 10)->update(['qty' => 6]);
falha(fn() => $ped->suspender(['configoptions' => ['contas' => 6]] + $e), 'mudaram', 'R7-01: suspensão');
ok($conta('orders/suspend.json') === $total, 'R7-01: suspensão não enviada');
$aoBuscar = null;
Manager::table('tblhosting')->where('id', 10)->update(['userid' => 1]);
$ped->sinc = true;
falha(fn() => $ped->alterar($sv(10, 'novo.com', 'cloudsites/linux/us', '1')), 'famílias', 'troca de família');
falha(fn() => $ped->trocarSenha($e), 'não troca senha', 'senha em e-mail');
$rotas['orders/suspend.json'] = $rotas['orders/unsuspend.json'] = ['actionstatus' => 'Success'];
$ped->suspender($e);
$ped->reativar($e);
ok($ultima('orders/suspend')['reason'] === 'Suspenso pelo WHMCS', 'suspensão');
$total = count($chamadas);
falha(fn() => $ped->entrar($e, '1.2.3.4'), 'gerenciado na página do serviço', 'painel recusado em serviço de e-mail');
ok(!str_contains(json_encode(array_slice($chamadas, $total)), 'generate-login-token'), 'e-mail: nenhum token de painel pedido');
$detalhesAntes = $rotas['eelite/us/details.json'];
$rotas['eelite/us/details.json'] = ['siteadminpassword' => 'Segredo#9'];
$ped->detalhes($e);
ok(!str_contains(implode('', $log), 'Segredo'), 'SEG-02: senha do detalhe do pedido fora do log');
$rotas['eelite/us/details.json'] = $detalhesAntes;
Manager::table('tblhosting')->where('id', 10)->update(['userid' => 2]);
$total = count($chamadas);
falha(fn() => $ped->entrar($e, '1.2.3.4'), 'mudou de cliente', 'C02: novo dono não entra no painel do anterior');
falha(fn() => $ped->encerrar($e), 'mudou de cliente', 'C02: nem opera o pedido');
ok(count($chamadas) === $total, 'C02: nada enviado');
Manager::table('tblhosting')->where('id', 10)->update(['userid' => 1]);
// serviço de outro cliente com o mesmo domínio não alcança o pedido 900
falha(fn() => $ped->encerrar($sv(12, 'novo.com', 'eelite/us')), 'sem vínculo', 'encerramento isolado por serviço');
$rotas['eelite/us/delete.json'] = [200, 'false'];
falha(fn() => $ped->encerrar($e), 'recusou', 'A02: exclusão recusada');
ok(Pedidos::vinculo(10)->pedido == 900, 'A02: vínculo mantido');
// Encerramento sem confirmação: só a situação Deleted na consulta conclui. O formato real da resposta é desconhecido; este é inventado.
$rotas['eelite/us/delete.json'] = ['formatonovo' => 'valor-secreto'];
$gravado = (array) Manager::table(Pedidos::TABELA)->where('servico', 10)->first();
foreach (['Active' => ['Active', 3], 'Pending Delete Restorable' => ['Pending Delete Restorable', 3], 'inválida' => ['', 1], 'HTTP 503' => [[503, ''], 1], 'pedido ausente' => [[200, '{"recsindb":"0"}'], 3]] as $st => [$remota, $consultas]) {
    $esperas = [];
    $aoEsperar = function () use (&$situacoes, $remota) { $situacoes[900] = $remota; };
    $total = $conta('eelite/us/delete.json');
    falha(fn() => $ped->encerrar($e), 'não confirmou', "encerramento incerto, consulta \"$st\"");
    ok(Pedidos::pendentes()[$pend()]['tipo'] === 'encerrar' && count($esperas) === $consultas && $conta('eelite/us/delete.json') === $total + 1, "encerramento incerto, consulta \"$st\": pendência mantida, sem reenvio");
    $aoEsperar = null;
    unset($situacoes[900]);
    falha(fn() => $ped->encerrar($e), 'operação sem confirmação', 'encerramento pendente bloqueia repetição');
    ok($conta('eelite/us/delete.json') === $total + 1, 'encerramento pendente: nada reenviado');
    $ped->resolver($pend(), false);
}
$comum = $rotas['eelite/us/delete.json'];
$rotas['eelite/us/delete.json'] = $marcador;
foreach ([500, 403] as $codigo) {
    $log = [];
    $aoEsperar = function () use (&$situacoes, $marcador, $codigo) { $situacoes[900] = [$codigo, $marcador[1]]; };
    $erro = falha(fn() => $ped->encerrar($e), 'HTTP 500. Campos recebidos: status, message.', "encerramento, marcador, consulta $codigo")->getMessage();
    $atividade = implode("\n", preg_grep('/^SeixasTec/', $log));
    ok(!str_contains($erro . $atividade, 'MARCADOR') && str_contains($atividade, "não concluiu. HTTP $codigo. Campos recebidos: status, message."), "encerramento, marcador, consulta $codigo: só o diagnóstico");
    $aoEsperar = null;
    unset($situacoes[900]);
    $ped->resolver($pend(), false);
}
$rotas['eelite/us/delete.json'] = $comum;
$esperas = [];
$aoEsperar = function () use (&$situacoes, &$esperas) { if (count($esperas) === 2) $situacoes[900] = 'Deleted'; };
$total = $conta('eelite/us/delete.json');
$ped->encerrar($e);
ok(Manager::table(Pedidos::TABELA)->count() === 0 && $esperas === [2, 3] && $conta('eelite/us/delete.json') === $total + 1, 'encerramento incerto e pedido Deleted: conclui sem reenvio');
ok(str_contains(implode("\n", $log), 'encerrar no serviço #10 ficou sem confirmação. A ResellerClub não confirmou a conclusão. Confira no painel antes de repetir. HTTP 200. Campos recebidos: formatonovo.'), 'encerramento incerto: nomes dos campos no log');
$aoEsperar = null;
unset($situacoes[900]);
Manager::table(Pedidos::TABELA)->insert($gravado);
$rotas['eelite/us/delete.json'] = ['actionstatus' => 'Success'];
$ped->encerrar($e);
ok(Manager::table(Pedidos::TABELA)->count() === 0, 'encerramento');

$cl = $sv(11, 'loja.com', 'cloudsites/linux/us', '300109', ['cpu' => 1, 'ram' => 1]);
$rotas['cloudsites/linux/us/add.json'] = ['entityid' => 901, 'actionstatus' => 'Success'];
$rotas['cloudsites/linux/us/addon/add.json'] = $rotas['cloudsites/linux/us/change-password.json'] = ['actionstatus' => 'Success'];
$rotas['cloudsites/linux/us/addon/add.json'] = function ($q) { return str_contains($q, 'ram_1') ? [400, '{"status":"ERROR","message":"sem ram"}'] : ['actionstatus' => 'Success']; };
falha(fn() => $ped->criar($cl), 'renovação automática', 'R11-01: cloud exige confirmação');
ok($conta('cloudsites/linux/us/add.json') === 0, 'R11-01: nada contratado');
conf('cloud_manual', 'on');
// Outra família: sem entityid fica pendente e não compra adicionais; com ele, a consulta conclui e segue para os adicionais.
[$certo, $buscaAntes, $guardadas] = [$rotas['cloudsites/linux/us/add.json'], $rotas['cloudsites/linux/us/search.json'], $chamadas];
$rotas['cloudsites/linux/us/add.json'] = [504, ''];
falha(fn() => $ped->criar($cl), 'HTTP 504', 'incerta, cloud sem entityid');
ok(Pedidos::pendentes() && $conta('cloudsites/linux/us/addon/add.json') === 0, 'incerta, cloud sem entityid: nenhum adicional comprado');
$ped->resolver($pend(), false);
$rotas['cloudsites/linux/us/add.json'] = ['entityid' => '901', 'actionstatus' => 'inventada'];
$situacoes[901] = 'InActive';
falha(fn() => $ped->criar($cl), 'Pedido informado na resposta: 901', 'incerta, cloud inativo');
ok(Pedidos::pendentes() && $conta('cloudsites/linux/us/addon/add.json') === 0, 'incerta, cloud inativo: nenhum adicional comprado');
unset($situacoes[901]);
$ped->resolver($pend(), false);
$chamadas = $guardadas;
falha(fn() => $ped->criar($cl), 'sem ram', 'R2-09: adicional recusado');
ok(Pedidos::vinculo(11)->pedido == 901, 'incerta, cloud: pedido vinculado');
[$rotas['cloudsites/linux/us/add.json'], $rotas['cloudsites/linux/us/search.json']] = [$certo, $buscaAntes];
$rotas['cloudsites/linux/us/addon/add.json'] = ['actionstatus' => 'Success'];
$ped->criar($cl);
ok($conta('cloudsites/linux/us/add.json') === 1, 'R2-09: repetição não recontrata');
ok($ultima('cloudsites/linux/us/add.json')['plan-id'] === '300109' && !isset($ultima('cloudsites/linux/us/add.json')['auto-renew']) && Pedidos::vinculo(11)->adicionais === 'cpu_1,ram_1' && $conta('cloudsites/linux/us/addon/add.json') === 3, 'RC-03: cloud com CPU e RAM adicionais');
$ped->alterar($cl);
ok($conta('cloudsites/linux/us/addon/add.json') === 3, 'cloud: repetição não compra');
$cpu = Manager::table('tblhostingconfigoptions')->where('relid', 11)->where('configid', 902);
$cpu->update(['qty' => 2]);
falha(fn() => $ped->alterar(['configoptions' => ['cpu' => 2, 'ram' => 1]] + $cl), 'cobra 2 unidades de cpu', 'R20-03: quantidade acima do que o addon contrata');
$cpu->update(['qty' => 1]);
Manager::table(Pedidos::TABELA)->where('servico', 11)->update(['adicionais' => 'cpu_1']);
Manager::table('tblhosting')->where('id', 11)->update(['domainstatus' => 'Active']);
falha(fn() => $ped->criar($cl), 'já vinculado', 'R14-01: serviço ativo não compra adicional pela criação');
ok($conta('cloudsites/linux/us/addon/add.json') === 3, 'R14-01: nada comprado');
Manager::table('tblhosting')->where('id', 11)->update(['domainstatus' => 'Pending']);
Manager::table(Pedidos::TABELA)->where('servico', 11)->update(['adicionais' => 'cpu_1']);
falha(fn() => $ped->alterar(['configoption2' => '999'] + $cl), 'não troca o plano', 'R3-04');
ok($conta('cloudsites/linux/us/addon/add.json') === 3, 'R3-04: nada comprado antes da recusa');
Manager::table(Pedidos::TABELA)->where('servico', 11)->update(['adicionais' => 'cpu_1,ram_1']);
$rv = $sv(12, 'x.com', 'resellerhosting/linux/us', '20');
Manager::table('tblhosting')->where('id', 12)->update(['billingcycle' => 'Annually']);
Manager::table(Pedidos::TABELA)->insert(['servico' => 12, 'cliente' => 1, 'pedido' => 970, 'familia' => 'resellerhosting/linux/us', 'customer' => 100, 'plano' => '10', 'conta' => '1']);
falha(fn() => $ped->alterar($rv), 'não troca o plano', 'R26-01: troca no meio do ciclo compraria meses não cobrados');
ok($conta('resellerhosting/linux/us/modify.json') === 0 && !Pedidos::pendentes() && Pedidos::vinculo(12)->plano === '10', 'R26-01: nada enviado nem gravado');
Pedidos::desvincular(Pedidos::vinculos()[12]);
Manager::table('tblhosting')->where('id', 12)->update(['billingcycle' => 'One Time']);
falha(fn() => $ped->alterar(['configoptions' => []] + $cl), 'Remova', 'retirada de adicional');
$ped->trocarSenha($cl);
ok(!str_contains(implode('', $log), 'Senha#Nova1') && !str_contains(implode('', $log), 'Senha%23Nova1'), 'senha nova fora do log');

$sv16 = $sv(16, 'c16.com', 'cloudsites/linux/us', '300109', ['cpu' => 1]);
Manager::table('tblhosting')->insert(['id' => 16, 'userid' => 1, 'packageid' => 501, 'domain' => 'c16.com', 'billingcycle' => 'Annually', 'domainstatus' => 'Pending']);
$rotas['cloudsites/linux/us/add.json'] = [504, ''];
Manager::table('tblhosting')->where('id', 16)->update(['domainstatus' => 'Cancelled']);
falha(fn() => $ped->criar($sv16), '"Cancelled"', 'R8-05: serviço cancelado não contrata');
Manager::table('tblhosting')->where('id', 16)->update(['domainstatus' => 'Suspended']);
falha(fn() => $ped->criar($sv16), '"Suspended"', 'R35-05: serviço suspenso não contrata');
Manager::table('tblhosting')->where('id', 16)->update(['domainstatus' => 'Pending', 'qty' => 5]);
falha(fn() => $ped->criar($sv16), 'quantidade 5', 'R35-03: quantidade maior que 1 não contrata');
Manager::table('tblhosting')->where('id', 16)->update(['qty' => 1]);
Manager::table('tblhosting')->where('id', 16)->update(['domainstatus' => 'Pending']);
$rotas['cloudsites/linux/us/search.json'] = ['recsindb' => '1', '1' => ['orders.orderid' => '917', 'entity.description' => 'C16.com', 'entity.customerid' => '200', 'entity.currentstatus' => 'Active']];
Manager::table('tbldomains')->insert(['id' => 16, 'userid' => 2, 'domain' => 'c16.com', 'registrar' => 'resellerclub', 'status' => 'Active']);
$busca = $rotas['domains/search.json'];
$donoDominio = '100';
$rotas['domains/search.json'] = function () use (&$donoDominio) { return ['recsindb' => '1', '1' => ['orders.orderid' => '77', 'entity.description' => 'c16.com', 'entity.customerid' => $donoDominio, 'entity.currentstatus' => 'Active']]; };
falha(fn() => $ped->criar($sv16), 'Conclua a movimentação', 'R11-03: domínio a caminho de outra conta não recebe serviço');
ok($conta('cloudsites/linux/us/add.json') === 1 && !Pedidos::pendentes(), 'R11-03: nada contratado nem reservado');
Manager::table('tbldomains')->insert(['id' => 17, 'userid' => 1, 'domain' => 'c16.com', 'registrar' => 'resellerclub', 'status' => 'Active']);
falha(fn() => $ped->criar($sv16), 'em mais de um cliente (#1, #2)', 'R27-01: contratação com dois donos locais');
falha(fn() => (new ReflectionMethod(Dominios::class, 'conferirLocal'))->invoke(new Dominios($api), ['id' => 16, 'cliente' => 2, 'dominio' => 'c16.com', 'customer' => 100, 'produtos' => []]), 'em mais de um cliente', 'R27-01: movimentação com dois donos locais');
Manager::table('tbldomains')->where('id', 17)->update(['registrar' => 'outro']);
falha(fn() => $ped->criar($sv16), 'em mais de um cliente (#1, #2)', 'R28-01: segundo dono em outro registrador');
Manager::table('tbldomains')->where('id', 17)->delete();
Manager::table('tbldomains')->where('id', 16)->update(['userid' => 1]);
$fixa = $rotas['domains/search.json'];
$vez = 0;
$rotas['domains/search.json'] = function () use ($fixa, &$vez) { if (++$vez === 2) Manager::table('tbldomains')->where('id', 16)->update(['userid' => 2]); return $fixa(); };
$nAntes = $conta('cloudsites/linux/us/add.json');
$semNada = $rotas['cloudsites/linux/us/search.json'];
$rotas['cloudsites/linux/us/search.json'] = ['recsindb' => '0'];
falha(fn() => $ped->criar($sv16), 'mudou de cliente, registrador ou situação', 'R30-02: domínio mudou de cliente durante a última consulta');
ok($vez === 2 && $conta('cloudsites/linux/us/add.json') === $nAntes && !Pedidos::pendentes(), 'R30-02: nada contratado nem reservado');
$rotas['cloudsites/linux/us/search.json'] = $semNada;
$rotas['domains/search.json'] = $fixa;
Manager::table('tbldomains')->where('id', 16)->update(['userid' => 2, 'status' => 'Cancelled']);
$pesquisa = $rotas['cloudsites/linux/us/search.json'];
$rotas['cloudsites/linux/us/search.json'] = function () { conf('cloud_manual', ''); return ['recsindb' => '0']; };
falha(fn() => $ped->criar($sv16), 'Confirme na configuração', 'R27-02: autorização retirada durante as consultas da contratação');
ok($conta('cloudsites/linux/us/add.json') === 1 && !Pedidos::pendentes(), 'R27-02: nada contratado nem reservado');
falha(fn() => (new ReflectionMethod($ped, 'operar'))->invoke($ped, $cl, Pedidos::vinculo(11), 'renovar', [], 'cloudsites/linux/us/renew.json', []), 'Confirme na configuração', 'R27-02: autorização retirada antes da renovação');
conf('cloud_manual', 'on');
$rotas['cloudsites/linux/us/search.json'] = $pesquisa;
Manager::table('tbldomains')->where('id', 16)->update(['status' => 'Active']);
Manager::table(Dominios::MOVIMENTOS)->insert(['dominio' => 'c16.com', 'tentativa' => 'a', 'origem' => 100, 'destino' => 200, 'pedido' => 77]);
Manager::table('tbldomains')->where('id', 16)->update(['userid' => 1]);
falha(fn() => $ped->criar($sv16), 'sendo movido', 'R20-01: domínio que voltou ao dono antigo no WHMCS espera a movimentação enviada');
$vazia = $rotas['cloudsites/linux/us/search.json'];
$rotas['cloudsites/linux/us/search.json'] = function () { Manager::table('tbldomains')->where('id', 16)->update(['userid' => 2]); return ['recsindb' => '0']; };
Manager::table(Dominios::MOVIMENTOS)->delete();
falha(fn() => $ped->criar($sv16), 'Conclua a movimentação', 'R20-02: domínio transferido durante a consulta');
ok($conta('cloudsites/linux/us/add.json') === 1 && !Pedidos::pendentes(), 'R20-02: nada contratado nem reservado');
$rotas['cloudsites/linux/us/search.json'] = $vazia;
Manager::table('tbldomains')->where('id', 16)->update(['userid' => 1]);
$donoDominio = '200';
falha(fn() => $ped->criar($sv16), 'Conclua a movimentação', 'R22-03: o dono no WHMCS também espera o domínio chegar à conta dele');
Manager::table('tbldomains')->where('id', 16)->update(['userid' => 2]);
falha(fn() => $ped->criar($sv16), 'já tem na ResellerClub o pedido 917', 'R18-02: domínio com pedido da família não recebe outro');
ok($conta('cloudsites/linux/us/add.json') === 1 && !Pedidos::pendentes(), 'R18-02: nada contratado nem reservado');
$rotas['cloudsites/linux/us/search.json'] = ['recsindb' => '0'];
falha(fn() => $ped->criar($sv16), '504', 'R6-03');
$total = $conta('cloudsites/linux/us/add.json');
$copia = (array) Manager::table(Pedidos::TABELA)->where('servico', 16)->first();
Manager::table(Pedidos::TABELA)->where('servico', 16)->delete();
$rotas['domains/search.json'] = ['recsindb' => '0'];
falha(fn() => $ped->criar($sv16), 'não foi encontrado na sua conta de revenda', 'R24-03: domínio ativo no WHMCS e ausente na revenda');
ok($conta('cloudsites/linux/us/add.json') === $total && !Pedidos::pendentes(), 'R24-03: nada contratado nem reservado');
Manager::table(Pedidos::TABELA)->insert($copia);
$rotas['domains/search.json'] = $busca;
Manager::table('tbldomains')->where('id', 16)->delete();
Manager::table('tblhosting')->insert(['id' => 18, 'userid' => 1, 'packageid' => 501, 'domain' => 'c16.com', 'billingcycle' => 'Annually', 'domainstatus' => 'Pending']);
$total = $conta('cloudsites/linux/us/add.json');
falha(fn() => $ped->criar($sv(18, 'c16.com', 'cloudsites/linux/us', '300109')), 'no serviço #16', 'R8-04: mesmo domínio por outro serviço');
ok($conta('cloudsites/linux/us/add.json') === $total && !Manager::table(Pedidos::TABELA)->where('servico', 18)->exists(), 'R8-04: sem segunda compra');
Manager::table('tblhosting')->where('id', 18)->delete();
$p16 = ['pedido' => 916, 'cliente' => 1, 'familia' => 'cloudsites/linux/us', 'customer' => 100, 'dominio' => 'c16.com', 'servicos' => [16], 'status' => 'Active', 'produtos' => [501 => 'x'], 'configuracoes' => ['s:16' => [501, '300109', '', 'seixastecrc:cloudsites/linux/us', 'Annually'], 's:17' => [501, '300109', '', 'seixastecrc:cloudsites/linux/us', 'Annually']]];
$c16 = ['contratacoes' => [16 => Pedidos::pendentes()[$pend()]['id']]];
falha(fn() => $ped->vincular($p16, 's:16', null, 'pix', '', 'nenhum'), 'não é a que estava na lista', 'R9-03: contratação surgida depois da lista não é concluída');
$linha = (array) Manager::table('tblhosting')->where('id', 16)->first();
$copia = (array) Manager::table(Pedidos::TABELA)->where('servico', 16)->first();
Manager::table('tblhosting')->where('id', 16)->delete();
falha(fn() => $ped->vincular($p16, 'p:501', null, 'pix', 'Annually', 'nenhum'), 'no serviço #16', 'R8-03: serviço excluído mantém a reserva');
falha(fn() => $ped->vincular($p16, 's:16', null, 'pix', '', 'nenhum'), 'foi excluído', 'R8-03: orienta a resolver');
$ped->resolver($pend(), true);
ok(!Pedidos::pendentes(), 'R8-03: confirmação libera o pedido para outro destino');
Manager::table('tblhosting')->insert($linha);
Manager::table(Pedidos::TABELA)->insert($copia);
Manager::table('tblhosting')->where('id', 16)->update(['userid' => 2]);
falha(fn() => $ped->vincular($p16, 'p:501', null, 'pix', 'Annually', 'nenhum'), 'contratação sem confirmação no serviço #16', 'R6-05: dono local mudou e a reserva continua valendo');
falha(fn() => $ped->vincular($p16, 's:16', null, 'pix', '', 'nenhum'), 'mudou de cliente', 'R6-05: nem para o novo dono');
Manager::table('tblhosting')->insert(['id' => 17, 'userid' => 2, 'packageid' => 501, 'domain' => 'c16.com', 'billingcycle' => 'Annually', 'domainstatus' => 'Active']);
$movido = ['cliente' => 2, 'customer' => 200, 'servicos' => [17]] + $p16;
$donos[916] = 200;
falha(fn() => $ped->vincular($movido, 's:17', null, 'pix', '', 'nenhum'), 'contratação sem confirmação no serviço #16', 'R7-04: pedido transferido continua reservado');
Manager::table('tblhostingconfigoptions')->where('relid', 16)->delete();
$copia = (array) Manager::table(Pedidos::TABELA)->where('servico', 16)->first();
Manager::table('tblproducts')->where('id', 501)->update(['configoption2' => '300110']);
$novo = $c16 + ['servicos' => [16], 'configuracoes' => ['s:16' => [501, '300110', '', 'seixastecrc:cloudsites/linux/us', 'Annually']]] + $movido;
falha(fn() => $ped->vincular($novo, 's:16', null, 'pix', '', 'nenhum'), 'enviou o plano 300109', 'R15-04: plano divergente exige decisão');
$ped->vincular($novo, 's:16', null, 'pix', '', 'nenhum', null, '300109');
ok(Pedidos::vinculo(16)->plano === '300109', 'R15-04: pedido continua no plano contratado');
Manager::table(Pedidos::TABELA)->where('servico', 16)->update($copia);
$ped->vincular($novo, 's:16', null, 'pix', '', 'nenhum', null, '300110');
ok(Pedidos::vinculo(16)->plano === '300110', 'R13-03: vale o plano conferido agora');
Manager::table('tblproducts')->where('id', 501)->update(['configoption2' => '300109']);
ok(Pedidos::vinculo(16)->cliente == 2 && Pedidos::vinculo(16)->customer == 200, 'R7-04: serviço e pedido no mesmo novo dono concluem a contratação');
Manager::table(Pedidos::TABELA)->where('servico', 16)->update($copia);
unset($donos[916]);
Manager::table('tblhosting')->where('id', 17)->delete();
$velho = fn($id) => ['recsindb' => '1', '1' => ['orders.orderid' => $id, 'entity.description' => 'c16.com', 'entity.customerid' => '200', 'entity.currentstatus' => 'Active']];
$rotas['cloudsites/linux/us/search.json'] = $velho('916');
falha(fn() => $ped->resolver($pend(), false), '916 existe', 'R7-04: pedido novo impede liberar');
$rotas['cloudsites/linux/us/search.json'] = ['recsindb' => '0'];
$ped->resolver($pend(), false);
ok(!Pedidos::pendentes(), 'R7-04: sem pedido no domínio, libera');
Manager::table(Pedidos::TABELA)->insert($copia);
Manager::table('tblhosting')->where('id', 16)->update(['userid' => 1, 'domainstatus' => 'Cancelled']);
falha(fn() => $ped->vincular($p16, 's:16', null, 'pix', '', 'nenhum'), 'situação', 'R6-08: serviço cancelado não recebe o pedido');
$comFatura = json_encode(['faturas' => [160]] + json_decode($copia['operacao'], true));
Manager::table(Pedidos::TABELA)->where('servico', 16)->update(['operacao' => $comFatura]);
$ped->resolver($pend(), true);
ok(!Pedidos::pendentes(), 'R12-03: confirmação com serviço cancelado libera o pedido');
ok(Manager::table(Pedidos::FATURAS)->where('item', 160)->value('usada') == 1, 'R14-03: a cobrança da contratação confirmada é consumida');
Manager::table(Pedidos::FATURAS)->where('item', 160)->delete();
Manager::table(Pedidos::TABELA)->insert($copia);
Manager::table('tblhosting')->where('id', 16)->update(['domainstatus' => 'Pending']);
$fatura(162, 'Paid', 16);
falha(fn() => $ped->vincular($c16 + ['faturas' => [16 => [162 => '162 (paga)']]] + $p16, 's:16', null, 'pix', '', 'nenhum'), '1 cobrança(s) a classificar', 'R19-01: recuperar a contratação também classifica as cobranças');
falha(fn() => $ped->vincular($c16 + ['faturas' => [16 => [162 => '162 (não paga)']]] + $p16, 's:16', null, 'pix', '', 'nenhum', 0), 'cobranças do serviço #16 mudaram', 'R22-01: fatura paga com a tela aberta');
$ped->vincular($c16 + ['faturas' => [16 => [162 => '162 (paga)']]] + $p16, 's:16', null, 'pix', '', 'nenhum', 0);
ok(Manager::table(Pedidos::FATURAS)->where('item', 162)->value('usada') == 1, 'R19-01: fatura substituta não compra outra renovação');
$nomes[916] = 'c16.com';
$antes = $conta('cloudsites/linux/us/addon/add.json');
$compras = $conta('cloudsites/linux/us/add.json');
$situacoes[916] = 'Suspended';
falha(fn() => $ped->criar($sv16), 'Suspended', 'R7-02: pedido suspenso não conclui a contratação');
ok($conta('cloudsites/linux/us/addon/add.json') === $antes, 'R7-02: nem compra adicional');
unset($situacoes[916]);
$ped->criar($sv16);
ok(Pedidos::vinculo(16)->adicionais === 'cpu_1' && $conta('cloudsites/linux/us/addon/add.json') === $antes + 1 && $conta('cloudsites/linux/us/add.json') === $compras, 'R6-03: contratação recuperada compra só o adicional que falta');
Manager::table(Pedidos::TABELA)->where('servico', 16)->update(['adicionais' => '']);
$rotas['cloudsites/linux/us/addon/add.json'] = function () { Manager::table('tblhostingconfigoptions')->where('relid', 16)->delete(); return ['actionstatus' => 'Success']; };
falha(fn() => $ped->alterar(['configoptions' => ['cpu' => 1, 'ram' => 1]] + $sv16), 'mudaram', 'R6-07');
ok($conta('cloudsites/linux/us/addon/add.json') === $antes + 2, 'R6-07: opção retirada durante a compra não é comprada');
$rotas['cloudsites/linux/us/addon/add.json'] = ['actionstatus' => 'Success'];
Pedidos::desvincular(Pedidos::vinculos()[16]);
Manager::table(Pedidos::FATURAS)->insert(['item' => 161, 'servico' => 16, 'meses' => 12, 'usada' => 1]);
Manager::table('tblhostingconfigoptions')->where('relid', 16)->delete();
falha(fn() => $ped->criar(['configoptions' => []] + $sv16), 'já foram usadas', 'R15-01: cobrança consumida não contrata de novo');
Manager::table(Pedidos::FATURAS)->where('item', 161)->delete();
Manager::table(Importacoes::TABELA)->insert(['chave' => 'pedido:916', 'tentativa' => 'a', 'dados' => json_encode(['o' => $p16])]);
falha(fn() => $ped->criar($sv16), 'importação incompleta', 'R6-04: importação sem alvo registrado bloqueia contratação do domínio');
Importacoes::descartar('pedido:916');
Manager::table('tblhosting')->where('id', 16)->delete();

// ---- Vínculo de pedidos existentes ----
Manager::table('tblhostingconfigoptions')->delete();
Manager::table('tblhosting')->whereIn('id', [10, 12])->update(['packageid' => 500]);
$o = fn($id, $dom, $c) => ['orders.orderid' => "$id", 'entity.description' => $dom, 'entity.customerid' => "$c", 'orders.endtime' => '1800000000', 'entity.currentstatus' => 'Active'];
foreach (Rc::FAMILIAS as $fam => $_) $rotas["$fam/search.json"] = ['recsindb' => '0'];
$rotas['eelite/us/search.json'] = ['recsindb' => '2', '1' => $o(900, 'novo.com', 100), '2' => $o(902, 'novo.com', 300)];
$sem = $ped->semVinculo()['pedidos'];
ok($sem[900]['servicos'] === [10] && $sem[902]['servicos'] === [], 'candidatos só do mesmo cliente');
falha(fn() => $ped->vincular($sem[900], 's:10', null, 'pix', ''), 'quantas contas', 'exige contas');
falha(fn() => $ped->vincular($sem[902], 's:10', 1, 'pix', ''), 'destino inválido', 'não vincula serviço de outro cliente');
falha(fn() => $ped->vincular($sem[900], 's:10', 4, 'pix', ''), 'cobra 2 conta(s)', 'A07: cobrança diferente das contas do pedido');
$fatura(50);
$fatura(51);
Manager::table(Pedidos::FATURAS)->whereIn('item', [50, 51])->delete();
falha(fn() => $ped->vincular($sem[900], 's:10', 2, 'pix', ''), '2 cobrança(s) a classificar: #50 (paga), #51 (paga)', 'R3-01: faturas pagas exigem decisão');
falha(fn() => $ped->vincular($sem[900], 's:10', 2, 'pix', '', null, 3), '2 cobrança(s) a classificar', 'R3-01: quantidade impossível');
Manager::table('tblinvoices')->where('id', 51)->update(['status' => 'Unpaid']);
$situacao = Manager::table('tblhosting')->where('id', 10)->value('domainstatus');
Manager::table('tblhosting')->where('id', 10)->update(['domainstatus' => 'Active']);
ok(array_values(Pedidos::cobrancas(10)) == ['50 (paga)', '51 (não paga)'], 'R16-01: a classificação não depende da situação do serviço');
Manager::table('tblhosting')->where('id', 10)->update(['domainstatus' => 'Pending']);
ok(array_values(Pedidos::cobrancas(10)) == ['50 (paga)', '51 (não paga)'], 'R14-04: em serviço pendente, a cobrança em aberto também é classificada');
Manager::table('tblhosting')->where('id', 10)->update(['domainstatus' => $situacao]);
Manager::table('tblinvoices')->where('id', 51)->update(['status' => 'Paid']);
falha(fn() => $ped->vincular($sem[900], 's:10', 2, 'pix', '', null, 1), 'cobranças do serviço #10 mudaram', 'R7-03: fatura paga depois da lista não é consumida');
$sem = $ped->semVinculo()['pedidos'];
$c10 = fn($c) => Manager::table('tblhosting')->where('id', 10)->update(['billingcycle' => $c]);
$c10('Monthly');
falha(fn() => $ped->vincular($sem[900], 's:10', 2, 'pix', '', null, 1), 'ou o ciclo', 'R15-03: ciclo trocado depois da lista');
$c10('Annually');
Manager::table('tblproducts')->where('id', 500)->update(['configoption2' => '20']);
falha(fn() => $ped->vincular($sem[900], 's:10', 2, 'pix', '', null, 1), 'o plano', 'R11-07: plano trocado depois da lista');
Manager::table('tblproducts')->where('id', 500)->update(['configoption2' => '']);
$situacoes[900] = 'Suspended';
falha(fn() => $ped->vincular($sem[900], 's:10', 2, 'pix', '', null, 1), 'mudou na ResellerClub', 'R7: pedido alterado depois da lista não é vinculado');
unset($situacoes[900]);
$antes = Manager::table('tblhosting')->where('id', 10)->value('domainstatus');
Manager::table('tblhosting')->where('id', 10)->update(['domainstatus' => 'Suspended']);
falha(fn() => $ped->vincular($sem[900], 's:10', 2, 'pix', '', null, 1), 'ativo na ResellerClub e suspenso', 'R25-05');
Manager::table('tblhosting')->where('id', 10)->update(['domainstatus' => $antes]);
ok($ped->vincular($sem[900], 's:10', 2, 'pix', '', null, 1) === 10 && Manager::table(Pedidos::FATURAS)->where(['item' => 51, 'usada' => 0, 'meses' => 12])->exists(), 'R3-01: renovação paga continua disponível');
$rotas['eelite/us/renew.json'] = ['actionstatus' => 'Success'];
$total = $conta('eelite/us/renew.json');
falha(fn() => $ped->renovar($e), 'ainda não foram aplicados', 'R9-01: contas cobradas e não aplicadas');
falha(fn() => $ped->renovar(['configoption1' => 'enterpriseemail/us', 'configoptions' => []] + $e), 'outra família', 'R9-01: produto de outra família não renova');
ok($conta('eelite/us/renew.json') === $total, 'R9-01: nada comprado');
$e2 = ['configoptions' => []] + $e;
$ped->renovar($e2);
falha(fn() => $ped->renovar($e2), 'Nenhuma fatura paga', 'R3-01: só a pendente renova');
ok( Pedidos::vinculo(10)->contas == 2, 'vincula existente');
$rotas['eelite/us/search.json'] = ['recsindb' => '2', '1' => $o(900, 'novo.com', 100), '2' => $o(903, 'novo.com', 100)];
Manager::table('tblhostingconfigoptions')->where('relid', 10)->delete();
$sem2 = $ped->semVinculo()['pedidos'];
ok($sem2[903]['servicos'] === [], 'A03: serviço vinculado não é oferecido');
falha(fn() => $ped->vincular(['servicos' => [10]] + $sem2[903], 's:10', 2, 'pix', ''), 'já tem vínculo', 'A03: vínculo existente não é trocado');
ok(Pedidos::vinculo(10)->pedido == 900, 'A03: vínculo original mantido');
Manager::table('tblhosting')->insert(['id' => 13, 'userid' => 1, 'packageid' => 501, 'domain' => 'novo.com', 'domainstatus' => 'Active']);
ok($ped->semVinculo()['pedidos'][903]['servicos'] === [], 'A03: produto de outra família não é oferecido');
$whmcs = [];
$falhaWhmcs = 'UpdateClientProduct';
$rotas['eelite/us/search.json']['2']['entity.currentstatus'] = 'Suspended';
$situacoes[903] = 'Suspended';
$susp = $ped->semVinculo()['pedidos'][903];
$opContas = fn() => (int) Manager::table('tblproductconfiglinks as l')->join('tblproductconfigoptions as c', 'c.gid', '=', 'l.gid')->where('l.pid', 500)->where('c.optionname', 'like', 'contas|%')->value('c.id');
falha(fn() => $ped->vincular($susp, 'p:500', 2, 'pix', 'Annually'), 'use Retomar', 'R26-04: importação sem conta adicional interrompida');
Manager::table('tblhostingconfigoptions')->insert(['relid' => 88, 'configid' => $opContas(), 'qty' => 3]);
$whmcs = [];
falha(fn() => Importacoes::retomar($api, 'pedido:903'), 'quantidade da opção contas foi alterado', 'R26-04: opção acrescentada pelo administrador');
ok(!in_array('UpdateClientProduct', array_column($whmcs, 0), true), 'R26-04: serviço não é alterado');
Manager::table('tblhostingconfigoptions')->where('relid', 88)->delete();
Manager::table('tblhosting')->where('id', 88)->delete();
Importacoes::descartar('pedido:903');
$whmcs = [];
falha(fn() => $ped->vincular($susp, 'p:500', 5, 'pix', 'Annually'), 'use Retomar', 'M04: serviço interrompido');
$falhaWhmcs = '';
falha(fn() => $ped->vincular($susp, 'p:500', 6, 'pix', 'Annually'), 'outro destino', 'M04: não mistura importações');
Manager::table('tblhosting')->where('id', 88)->update(['userid' => 2]);
falha(fn() => Importacoes::retomar($api, 'pedido:903'), 'não corresponde mais', 'RC-12: serviço local mudou de cliente');
Manager::table('tblhosting')->where('id', 88)->update(['userid' => 1]);
Manager::table('tblhosting')->where('id', 88)->update(['billingcycle' => 'Monthly']);
falha(fn() => Importacoes::retomar($api, 'pedido:903'), 'ciclo', 'R7-06: ciclo alterado interrompe a retomada');
Manager::table('tblhosting')->where('id', 88)->update(['billingcycle' => 'Annually', 'orderid' => 10]);
falha(fn() => Importacoes::retomar($api, 'pedido:903'), 'ordem', 'R13-07: serviço reassociado a outro pedido');
Manager::table('tblhosting')->where('id', 88)->update(['orderid' => 9]);
Manager::table('tblhosting')->where('id', 88)->update(['billingcycle' => 'Annually']);
Manager::table(Pedidos::TABELA)->insert(['servico' => 88, 'cliente' => 1, 'pedido' => 999, 'familia' => 'eelite/us', 'customer' => 100, 'conta' => '1']);
falha(fn() => $ped->vincular(['servicos' => [15]] + $susp, 's:15', 2, 'pix', ''), 'importação incompleta', 'R4-02: pedido em importação não vai para outro serviço');
Manager::table(Pedidos::TABELA)->where('servico', 88)->delete();
falha(fn() => $ped->criar($sv(88, 'novo.com', 'eelite/us', '', ['contas' => 3])), 'importação incompleta', 'R5-02: serviço em importação não contrata');
Manager::table('tblhostingconfigoptions')->where('relid', 88)->delete();
Manager::table(Pedidos::TABELA)->insert(['servico' => 88, 'cliente' => 1, 'pedido' => 999, 'familia' => 'eelite/us', 'customer' => 100, 'conta' => '1']);
$antes = count($whmcs);
falha(fn() => Importacoes::retomar($api, 'pedido:903'), 'outro pedido', 'R3-06');
ok(!in_array('UpdateClientProduct', array_column(array_slice($whmcs, $antes), 0), true), 'R3-06: serviço vinculado a outro pedido não é alterado');
Pedidos::desvincular(Pedidos::vinculos()[88]);
Manager::table('tblproducts')->where('id', 500)->update(['configoption3' => '4']);
falha(fn() => Importacoes::retomar($api, 'pedido:903'), 'com outro destino', 'R12-04: contas incluídas alteradas');
Manager::table('tblproducts')->where('id', 500)->update(['configoption3' => '2']);
Manager::table('tblproducts')->where('id', 500)->update(['configoption1' => 'enterpriseemail/us']);
falha(fn() => Importacoes::retomar($api, 'pedido:903'), 'do produto #500 mudaram', 'R6-09: produto reconfigurado');
Manager::table('tblproducts')->where('id', 500)->update(['configoption1' => 'eelite/us']);
$rotas['eelite/us/search.json']['2']['orders.endtime'] = $prazos[903] = '1810000000';
$prazos[903] = '1805000000';
falha(fn() => Importacoes::retomar($api, 'pedido:903'), '(expira)', 'R9-05');
$antes = count($whmcs);
falha(fn() => Importacoes::retomar($api, 'pedido:903'), 'mudou na ResellerClub', 'R9-05: renovado durante a importação não grava o vencimento antigo');
ok(count($whmcs) === $antes, 'R9-05: nada gravado');
$prazos[903] = '1810000000';
$rotas['eelite/us/search.json']['2']['orders.endtime'] = '1811000000';
falha(fn() => Importacoes::retomar($api, 'pedido:903'), '(expira)', 'R9-05');
$rotas['eelite/us/search.json']['2']['orders.endtime'] = '1810000000';
$antes = count($whmcs);
falha(fn() => Importacoes::retomar($api, 'pedido:903'), '(expira)', 'R8-09: vencimento alterado pede nova conferência');
ok(count($whmcs) === $antes && Importacoes::abertas()['pedido:903']['dados']['o']['expira'] === '1810000000', 'R8-09: nada gravado no serviço; a lista mostra o valor novo');
$fatura(880, 'Paid', 88);
falha(fn() => Importacoes::retomar($api, 'pedido:903', 0, []), 'cobranças do serviço #88 mudaram', 'R15-02: cobrança não vista não é consumida');
Manager::table('tblinvoices')->where('id', 880)->update(['status' => 'Unpaid']);
Manager::table('tblhosting')->where('id', 88)->update(['domainstatus' => 'Pending']);
$antes = count($whmcs);
Manager::table('tblorders')->where('id', 9)->update(['status' => 'Pending']);
falha(fn() => Importacoes::retomar($api, 'pedido:903'), '1 cobrança(s) a classificar', 'R14-05: cobrança surgida durante a importação');
ok(Manager::table('tblorders')->where('id', 9)->value('status') === 'Pending', 'R28-03: pedido não é aceito antes de conferir as cobranças');
Manager::table('tblorders')->where('id', 9)->update(['status' => 'Active']);
ok(count($whmcs) === $antes, 'R18-03: nada muda no serviço antes de conferir as cobranças');
$meses = Manager::table(Pedidos::FATURAS)->where('item', 880)->value('meses');
Manager::table(Pedidos::FATURAS)->where('item', 880)->update(['meses' => 0]);
falha(fn() => Importacoes::retomar($api, 'pedido:903', 1), 'é proporcional', 'R27-04: proporcional a renovar travaria as seguintes');
Manager::table(Pedidos::FATURAS)->where('item', 880)->update(['meses' => $meses]);
Manager::table('tblhosting')->where('id', 88)->update(['domainstatus' => 'Active']);
ok(Importacoes::abertas()['pedido:903']['faturas'] == [880 => '880 (não paga)'], 'R16-01: fatura em aberto continua na lista depois de o serviço deixar de estar pendente');
ok(seixastecrc_a_renovar('pedido:903', true)['html'] !== '' && Importacoes::abertas()['pedido:903']['faturas'] == [880 => '880 (não paga)'], 'R14-05: a tela pede a quantidade');
$antes = count($whmcs);
falha(fn() => Importacoes::retomar($api, 'pedido:903', 0), 'alterado no WHMCS durante a importação', 'R22-05: ajuste do administrador no serviço não é sobrescrito');
ok(!in_array('UpdateClientProduct', array_column(array_slice($whmcs, $antes), 0), true), 'R22-05: nada gravado');
Manager::table('tblhosting')->where('id', 88)->update(['domainstatus' => 'Suspended', 'nextduedate' => Rc::data('1810000000')]);
$buscas = 0;
$antes = count($whmcs);
$aoBuscar = function () use (&$buscas) { if (++$buscas === 2) Manager::table('tblorders')->where('id', 9)->update(['status' => 'Cancelled']); };
falha(fn() => Importacoes::retomar($api, 'pedido:903', 0), '"Cancelled"', 'R24-04: pedido cancelado durante a consulta');
ok(!in_array('UpdateClientProduct', array_column(array_slice($whmcs, $antes), 0), true), 'R24-04: item não é ativado');
$aoBuscar = null;
Manager::table('tblorders')->where('id', 9)->update(['status' => 'Active']);
$opcao = $opContas();
Manager::table('tblhostingconfigoptions')->insert(['relid' => 88, 'configid' => $opcao, 'qty' => 4]);
falha(fn() => Importacoes::retomar($api, 'pedido:903', 0), 'quantidade da opção', 'R23-02: contas ajustadas no WHMCS não são sobrescritas');
Manager::table('tblhostingconfigoptions')->where('relid', 88)->delete();
Manager::table('tblhosting')->insert(['id' => 87, 'userid' => 1, 'packageid' => 500, 'domain' => Manager::table('tblhosting')->where('id', 88)->value('domain'), 'domainstatus' => 'Active']);
$antes = count($whmcs);
falha(fn() => Importacoes::retomar($api, 'pedido:903', 0), 'já tem o serviço #87 sem vínculo', 'R34-01: outro serviço surgido durante a importação');
ok(!in_array('UpdateClientProduct', array_column(array_slice($whmcs, $antes), 0), true), 'R34-01: nada gravado');
Manager::table('tblhosting')->where('id', 87)->delete();
$aoChamar = function ($c) { if ($c === 'UpdateClientProduct') Manager::table('tblorders')->where('id', 9)->update(['status' => 'Cancelled']); };
falha(fn() => Importacoes::retomar($api, 'pedido:903', 0), '"Cancelled"', 'R33-04: pedido cancelado durante a gravação');
ok(!isset(Pedidos::vinculos()[88]) && isset(Importacoes::abertas()['pedido:903']), 'R33-04: sem vínculo e ainda pendente');
Manager::table('tblorders')->where('id', 9)->update(['status' => 'Active']);
$aoChamar = function ($c) { if ($c === 'UpdateClientProduct') Manager::table('tblhosting')->where('id', 88)->update(['orderid' => 10]); };
falha(fn() => Importacoes::retomar($api, 'pedido:903', 0), 'o pedido, o ciclo', 'R35-04: serviço reassociado a outro pedido durante a gravação');
ok(!isset(Pedidos::vinculos()[88]), 'R35-04: vínculo não é gravado');
Manager::table('tblhosting')->where('id', 88)->update(['orderid' => 9]);
$aoChamar = function ($c) { if ($c === 'UpdateClientProduct') Manager::table('tblhosting')->where('id', 88)->update(['billingcycle' => 'Monthly']); };
falha(fn() => Importacoes::retomar($api, 'pedido:903', 0), 'importado como Annually', 'R29-02: ciclo trocado durante a gravação');
ok(!isset(Pedidos::vinculos()[88]), 'R29-02: vínculo não é gravado');
Manager::table('tblhosting')->where('id', 88)->update(['billingcycle' => 'Annually']);
Manager::table('tblproducts')->insert(['id' => 599] + (array) Manager::table('tblproducts')->find(500));
foreach (Manager::table('tblproductconfiglinks')->where('pid', 500)->pluck('gid') as $gid) Manager::table('tblproductconfiglinks')->insert(['gid' => $gid, 'pid' => 599]);
$aoChamar = function ($c) { if ($c === 'UpdateClientProduct') Manager::table('tblhosting')->where('id', 88)->update(['packageid' => 599]); };
falha(fn() => Importacoes::retomar($api, 'pedido:903', 0), 'o domínio, o produto', 'R30-01: produto trocado durante a gravação');
ok(!isset(Pedidos::vinculos()[88]), 'R30-01: vínculo não é gravado');
$aoChamar = null;
Manager::table('tblhosting')->where('id', 88)->update(['packageid' => 500]);
Manager::table('tblproducts')->where('id', 599)->delete();
Manager::table('tblproductconfiglinks')->where('pid', 599)->delete();
ok(Importacoes::retomar($api, 'pedido:903', 0) === 88 && Manager::table(Pedidos::FATURAS)->where('item', 880)->value('usada') == 1 && count(array_filter($whmcs, fn($x) => $x[0] === 'AddOrder')) === 1, 'M04: serviço retomado sem outro pedido');
ok(Manager::table('tblhostingconfigoptions')->where('relid', 88)->value('qty') == 3 && end($whmcs)[1]['autorecalc'] === true, 'A07: contas adicionais entram no preço');
ok(Manager::table('tblhosting')->where('id', 88)->value('domainstatus') === 'Suspended', 'M02: situação suspensa preservada');
falha(fn() => $ped->vincular($susp, 'p:500', 5, 'pix', 'Annually'), 'já foi vinculado', 'RC-13: lista antiga não cria outro serviço');
$rotas['cloudsites/linux/us/search.json'] = ['recsindb' => '1', '1' => $o(904, 'nuvem.com', 100)];
Manager::table('tblhosting')->insert(['id' => 14, 'userid' => 1, 'packageid' => 501, 'domain' => 'nuvem.com', 'domainstatus' => 'Active']);
$nuvem = $ped->semVinculo()['pedidos'][904];
falha(fn() => $ped->vincular($nuvem, 's:14', null, 'pix', ''), 'informe os adicionais', 'RC-04: adicionais atuais são obrigatórios');
falha(fn() => $ped->vincular($nuvem, 's:14', null, 'pix', '', 'cpu_1'), 'não cobra por isso', 'R2-08: adicional sem cobrança');
falha(fn() => $ped->vincular($nuvem, 'p:501', null, 'pix', 'Annually', 'cpu_1'), 'não tem a opção configurável "cpu|', 'R2-08: produto sem a opção');
Manager::table('tblproductconfiglinks')->insert(['gid' => 70, 'pid' => 501]);
Manager::table('tblproductconfigoptions')->insert(['id' => 71, 'gid' => 70, 'optionname' => 'cpu|CPU', 'optiontype' => 3]);
Manager::table('tblproductconfigoptionssub')->insert(['id' => 72, 'configid' => 71, 'optionname' => 'Sim']);
Manager::table('tblhosting')->where('id', 88)->update(['id' => 89]);
Manager::table(Pedidos::TABELA)->where('servico', 88)->update(['servico' => 89]);
$antes = count($whmcs);
falha(fn() => $ped->vincular($nuvem, 'p:501', null, 'pix', 'Annually', 'cpu_1'), 'já tem o serviço #14 sem vínculo', 'R33-02: serviço existente sem vínculo impede criar outro');
ok(!in_array('AddOrder', array_column(array_slice($whmcs, $antes), 0), true) && !Importacoes::abertas(), 'R33-02: nada criado');
Manager::table('tblhosting')->where('id', 14)->update(['domainstatus' => 'Cancelled']);
$ped->vincular($nuvem, 'p:501', null, 'pix', 'Annually', 'cpu_1');
Manager::table('tblhosting')->where('id', 14)->update(['domainstatus' => 'Active']);
ok(Manager::table('tblhostingconfigoptions')->where(['relid' => 88, 'configid' => 71])->value('qty') == 1 && Pedidos::vinculo(88)->adicionais === 'cpu_1', 'R2-08: importação cobra o adicional');
Pedidos::desvincular(Pedidos::vinculos()[88]);
Manager::table('tblhosting')->where('id', 88)->delete();
Manager::table('tblhostingconfigoptions')->insert(['relid' => 14, 'configid' => 71, 'optionid' => 72, 'qty' => 1]);
falha(fn() => $ped->vincular($nuvem, 's:14', null, 'pix', '', 'nenhum'), 'o pedido não tem', 'R3-10: cobrança sem adicional no pedido');
$qtd = fn() => (new ReflectionMethod(Pedidos::class, 'quantidade'))->invoke(null, 14, 'cpu');
Manager::table('tblproductconfigoptions')->insert(['id' => 79, 'gid' => 79, 'optionname' => 'cpu|Antiga', 'optiontype' => 3]);
Manager::table('tblhostingconfigoptions')->insert(['relid' => 14, 'configid' => 79, 'optionid' => 0, 'qty' => 4]);
ok($qtd() === 1, 'R32-03: opção de grupo que o produto não usa mais não conta');
Manager::table('tblproductconfiglinks')->insert(['gid' => 79, 'pid' => 501]);
falha($qtd, 'mais de uma opção', 'R32-03: duas opções vigentes com o mesmo nome');
foreach (['tblproductconfiglinks' => 'gid', 'tblproductconfigoptions' => 'id', 'tblhostingconfigoptions' => 'configid'] as $tabela => $coluna) Manager::table($tabela)->where($coluna, 79)->delete();
Manager::table('tblhosting')->where('id', 14)->update(['qty' => 2]);
falha(fn() => $ped->vincular($nuvem, 's:14', null, 'pix', '', 'cpu_1'), 'quantidade 2', 'R35-03: quantidade maior que 1 não vincula');
Manager::table('tblhosting')->where('id', 14)->update(['qty' => 1]);
$gravar = fn() => (new ReflectionMethod($ped, 'gravarVinculo'))->invoke($ped, $nuvem, 14, null, 'cpu_1');
foreach (['Suspended' => 'suspenso no WHMCS', 'Cancelled' => 'mudou de cliente, domínio, produto ou situação'] as $st => $erro) {
    Manager::table('tblhosting')->where('id', 14)->update(['domainstatus' => $st]);
    falha($gravar, $erro, "R31-03: serviço passou a $st antes da gravação");
}
Manager::table('tblhosting')->where('id', 14)->update(['domainstatus' => 'Active']);
Manager::table('tblproducts')->where('id', 501)->update(['configoption1' => 'cloudsites/windows/us']);
falha($gravar, 'mudaram. Confira', 'R31-04: família do produto trocada antes da gravação');
Manager::table('tblproducts')->where('id', 501)->update(['configoption1' => 'cloudsites/linux/us']);
ok(!isset(Pedidos::vinculos()[14]), 'R31-03, R31-04: vínculo não é gravado');
$ped->vincular($nuvem, 's:14', null, 'pix', '', 'cpu_1');
$antes = $conta('cloudsites/linux/us/addon/add.json');
$ped->alterar($sv(14, 'nuvem.com', 'cloudsites/linux/us', '300109', ['cpu' => 1, 'ram' => 1]));
ok($conta('cloudsites/linux/us/addon/add.json') === $antes + 1 && $ultima('addon/add')['addon'] === 'ram_1', 'RC-04: só compra o que falta');
$hosp = $sv(14, 'nuvem.com', 'cloudsites/linux/us', '300109', ['cpu' => 1, 'ram' => 1]);
$rotas['customers/generate-login-token.json'] = [200, 'TOK+1'];
falha(fn() => $ped->entrar($hosp, '1.2.3.4'), 'https://', 'painel sem https');
conf('painel', 'https://painel.ex.com/');
ok($ped->entrar($hosp, '1.2.3.4') === 'https://painel.ex.com/servlet/AutoLoginServlet?userLoginId=TOK%2B1&role=customer', 'acesso único');
ok(!str_contains(implode('', $log), 'TOK+1'), 'token fora do log');
$estado = Manager::table('tblhosting')->where('id', $hosp['serviceid'])->value('domainstatus');
foreach (['Suspended', 'Cancelled', 'Fraud'] as $s) {
    Manager::table('tblhosting')->where('id', $hosp['serviceid'])->update(['domainstatus' => $s]);
    falha(fn() => $ped->entrar($hosp, '1.2.3.4'), 'não está ativo', "SEG-01: serviço $s não abre o painel");
}
Manager::table('tblhosting')->where('id', $hosp['serviceid'])->update(['domainstatus' => $estado]);
$rotas['eelite/us/search.json'] = ['recsindb' => '1', '1' => $o(902, 'novo.com', 300)];

// ---- Telas, formulário e ganchos ----
$tela = function (string $aba) use ($api) { ob_start(); ('seixastecrc_aba_' . $aba)($api); return ob_get_clean(); };
$whmcs = [];
Manager::table('tblhosting')->insert([['id' => 870, 'packageid' => 500, 'domainstatus' => 'Active'], ['id' => 871, 'packageid' => 500, 'domainstatus' => 'Suspended']]);
Manager::table('tblhosting')->insert(['id' => 872, 'packageid' => 500, 'domainstatus' => 'Active']);
$aoChamar = function ($c, $x) { if ($x['serviceid'] === 870) Manager::table('tblhosting')->where('id', 872)->update(['packageid' => 777]); };
ok(str_ends_with($p->recalcularRecorrentes(), 'não foram alterados: #872'), 'R27-05: serviço que saiu do módulo durante o lote');
$aoChamar = null;
$ids = array_column(array_column($whmcs, 1), 'serviceid');
ok(!in_array(872, $ids), 'R27-05: valor negociado preservado');
Manager::table('tblhosting')->where('id', 872)->delete();
ok(in_array(870, $ids) && !in_array(871, $ids), 'R14-06: recálculo só nos ativos, como a tela diz');
Manager::table('tblhosting')->whereIn('id', [870, 871])->delete();
$whmcs = [];
ok(str_contains($tela('inicio'), 'em funcionamento') && str_contains($tela('inicio'), 'desligada') && $ultima('reseller-balance') === null, 'R10-06: saldo só é consultado se ligado');
conf('saldo', 'on');
$rotas['billing/reseller-balance.json'] = ['sellingcurrencysymbol' => 'BRL', 'sellingcurrencybalance' => '70.86', 'sellingcurrencylockedbalance' => '0'];
$rotas['resellers/promo-details.json'] = ['1' => ['productkey' => 'domcno', 'isactive' => 'true', 'starttime' => '1', 'endtime' => '4000000000', 'actiontype' => 'addnewdomain', 'period' => '1', 'customerprice' => '9.9']];
Manager::table('tblproductgroups')->insert(['id' => 1, 'name' => '<b>G']);
foreach (['inicio' => '70.86', 'clientes' => 'caio@ex.com', 'dominios' => 'raa.com', 'tlds' => 'domcno', 'produtos' => '&lt;b&gt;G', 'servicos' => 'novo.com'] as $aba => $trecho) ok(str_contains($tela($aba), $trecho), "tela $aba");
Manager::table('tbldomainpricing')->where('extension', '.org')->delete();
$m = seixastecrc_marca('org', $p->tldsForaDoWhmcs()['org']);
ok(str_contains($tela('tlds'), $m), 'R7-08: marca da tela');
Manager::table(Dominios::MOVIMENTOS)->insert(['dominio' => 'indo.com', 'tentativa' => 'a', 'origem' => 100, 'destino' => 200, 'pedido' => 77]);
$mov = seixastecrc_marca('indo.com', Dominios::movimentos()['indo.com']);
ok(str_contains($tela('dominios'), $mov), 'R20-01: movimentação aparece na tela');
ob_start();
seixastecrc_executar($api, 'movimento_liberar', ['itens' => [$mov]]);
ok(ob_get_clean() !== '' && Dominios::movimentos(), 'R20-01: encerrar exige a confirmação');
Manager::table(Dominios::MOVIMENTOS)->update(['tentativa' => 'b']);
ob_start();
seixastecrc_executar($api, 'movimento_liberar', ['itens' => [$mov], 'confirmo' => '1']);
ok(ob_get_clean() !== '' && Dominios::movimentos(), 'R21-03: tela antiga não encerra outra tentativa');
$mov = seixastecrc_marca('indo.com', Dominios::movimentos()['indo.com']);
ob_start();
seixastecrc_executar($api, 'movimento_liberar', ['itens' => [$mov], 'confirmo' => '1']);
ok(str_contains(ob_get_clean(), 'encerrada') && !Dominios::movimentos(), 'R20-01: movimentação encerrada pelo administrador');
$whmcs = [];
conf('moeda', 'USD');
ob_start();
seixastecrc_executar($api, 'tld_criar', ['itens' => [$m]]);
ok(str_contains(ob_get_clean(), 'os dados mudaram') && !in_array('CreateOrUpdateTLD', array_column($whmcs, 0), true), 'R7-08: moeda trocada depois da tela não cria TLD');
conf('moeda', 'BRL');
ob_start();
seixastecrc_executar($api, 'tld_criar', ['itens' => [$m]]);
ok(str_contains(ob_get_clean(), 'TLD criado') && end($whmcs)[1]['currency_code'] === 'BRL', 'R7-08: cria na moeda apresentada');
$tld = end($whmcs)[1];
ok(array_keys($tld['register']) === [1] && array_keys($tld['renew']) === [1] && $tld['id_protection'] === false, 'R16-05: TLD nasce só com o menor período e sem proteção');
$p->gravarTld('ai', Precos::calcular(['addnewdomain' => ['2' => '10'], 'renewdomain' => ['2' => '10'], 'addtransferdomain' => ['1' => '10']]), ['cotacoes' => $p->tldsForaDoWhmcs()['org']['cotacoes'] ?? (new ReflectionMethod($p, 'moedas'))->invoke(null)[2]], true);
$ai = fn($t) => $p->gravarTld('ai', Precos::calcular(['addnewdomain' => ['2' => '10'], 'renewdomain' => ['2' => '10'], 'addtransferdomain' => $t]), ['cotacoes' => (new ReflectionMethod($p, 'moedas'))->invoke(null)[2]], true);
foreach ([[['2' => '10']], [['1' => '10', '2' => '10']]] as [$t]) {
    $ai($t);
    ok(end($whmcs)[1]['transfer'] === [2 => 20.0], 'R23-05: .ai nasce com a transferência de 2 anos');
}
$ai(['1' => '10']);
ok(end($whmcs)[1]['renew'] === [2 => 20.0] && !isset(end($whmcs)[1]['transfer']), 'R16-04, R17-04: .ai nasce com 2 anos e sem transferência de 1 ano');
Manager::table('tbldomainpricing')->insert(['id' => 3, 'extension' => '.org', 'autoreg' => 'outro']);
conf('usar_promo', 'on');
ok($p->diferencasTlds()['com']['novo']['register'][1] === 9.9, 'promoção no primeiro ano');
$x = $p->diferencasTlds()['com'];
$nAntes = count($whmcs);
falha(fn() => $p->gravarTld('com', ['promo_ate' => time() - 1] + $x['novo'], $x['antes']), 'A promoção terminou', 'R30-06: promoção vencida durante a rotina');
ok($x['novo']['promo_ate'] === 4000000000 && !in_array('CreateOrUpdateTLD', array_column(array_slice($whmcs, $nAntes), 0), true), 'R30-06: nada gravado');
ob_start();
$m = seixastecrc_marca('com', $p->diferencasTlds()['com']);
seixastecrc_executar($api, 'tld_atualizar', ['itens' => [$m, 'com', 'xyz']]);
$h = ob_get_clean();
ok(str_contains($h, 'os dados mudaram'), 'linha diferente da conferida é recusada');
ok(str_contains($h, 'com: preço atualizado') && str_contains($h, 'xyz não está mais na lista'), 'formulário trata cada item');
ob_start();
seixastecrc_executar($api, 'recorrente_dominio', []);
ok(str_contains(ob_get_clean(), 'Marque a confirmação'), 'recorrente exige confirmação');
falha(fn() => seixastecrc_executar($api, 'nada', []), 'desconhecida', 'ação desconhecida');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['acao' => 'recorrente_dominio', 'confirmo' => 1];
$whmcs = [];
ob_start();
seixastecrc_output(['modulelink' => 'addonmodules.php?module=seixastecrc']);
ok(str_contains(ob_get_clean(), 'token inválido') && !$whmcs, 'POST sem token não executa');
ok(count(array_diff(['ClientAdd', 'ClientEdit', 'PreDeleteClient', 'DailyCronJob', 'AdminHomeWidgets'], array_keys($hooks))) === 0, 'ganchos registrados');
$log = [];
$hooks['ClientAdd'](['client_id' => 1]);
$hooks['PreDeleteClient'](['userid' => 9]);
ok($log === [], 'automações começam desligadas');
foreach (['sinc_clientes', 'excluir_clientes'] as $x) conf($x, 'on');
Manager::table('tblclients')->insert([['id' => 4, 'firstname' => 'Dan', 'email' => 'dan@ex.com', 'status' => 'Active'], ['id' => 5, 'firstname' => 'Eva', 'email' => 'caio@ex.com', 'status' => 'Active']]);
$rotas['customers/v2/signup.xml'] = [200, 'true'];
$hooks['ClientAdd'](['client_id' => 4]);
ok(Clientes::vinculado(4) === null && Rc::id(1.5) === null && Rc::id('0') === null && Rc::id(7) === 7, 'R11-04: "true" não vira a conta 1');
$rotas['customers/v2/signup.xml'] = [200, '<int>400</int>'];
$rotas['customers/modify.json'] = $rotas['customers/delete.json'] = [200, 'true'];
$hooks['ClientAdd'](['client_id' => 4, 'password' => 'Ab1!&quot;xyz']);
ok(Clientes::vinculado(4) === 400 && strlen($ultima('signup')['passwd']) > 8 && $ultima('signup')['passwd'] !== 'Ab1!"xyz', 'gancho: cadastro cria e vincula');
$hooks['ClientAdd'](['client_id' => 5]);
ok(Clientes::vinculado(5) === null && str_contains(end($log), 'Confirme o vínculo'), 'gancho: e-mail de outra conta não é vinculado');
$hooks['ClientEdit'](['userid' => 4, 'email' => 'novo@ex.com', 'olddata' => ['email' => 'dan@ex.com']]);
ok($ultima('customers/modify')['customer-id'] === '400', 'gancho: edição usa o ID vinculado');
ok(!isset($hooks['UserChangePassword']), 'R25-01, R25-06: senha do cliente não sai do WHMCS');
$rotas['customers/delete.json'] = [503, ''];
$hooks['PreDeleteClient'](['userid' => 4]);
ok($c->concluirExclusoes() === '' && Clientes::vinculado(4) === 400 && $ultima('customers/delete') === null, 'R11-02: cliente que continua no WHMCS não é excluído');
Manager::table('tblclients')->where('id', 4)->delete();
conf('excluir_clientes', '');
$nAntes = $conta('customers/delete.json');
ok(str_contains($c->concluirExclusoes(), '#4 mantido') && $conta('customers/delete.json') === $nAntes && Clientes::vinculado(4) === 400, 'R30-04: opção desligada depois da anotação não exclui');
conf('excluir_clientes', 'on');
ok($c->concluirExclusoes() === '' && Clientes::vinculado(4) === 400 && $conta('customers/delete.json') === $nAntes, 'R31-01: religar a opção não retoma a exclusão preservada');
Clientes::anotarExclusao(4, true);
$hooks['AddonModuleConfigSave']([]);
ok($c->concluirExclusoes() === '' && Clientes::vinculado(4) === 400 && $conta('customers/delete.json') === $nAntes, 'R32-01: opção desligada e religada antes do cron');
Clientes::anotarExclusao(4, true);
ok(str_contains($c->concluirExclusoes(), '#4 falhou') && Clientes::vinculado(4) === 400, 'R4-05: exclusão sem confirmação mantém o vínculo');
ok($c->concluirExclusoes() === '' && Clientes::vinculado(4) === 400, 'R33-01: cada autorização vale uma tentativa');
Clientes::anotarExclusao(4, true);
falha(fn() => $c->excluir(4), '', 'R34-04: exclusão manual sem confirmação');
ok($c->concluirExclusoes() === '' && Clientes::vinculado(4) === 400, 'R34-04: o cron não repete a exclusão manual');
Manager::table(Clientes::TABELA)->insert(['cliente' => 41, 'customer' => 410, 'conta' => '1']);
foreach ([4, 41] as $x) Clientes::anotarExclusao($x, true);
$rotas['customers/delete.json'] = function () use (&$hooks) { $hooks['AddonModuleConfigSave']([]); return [503, '']; };
$nAntes = $conta('customers/delete.json');
$x = $c->concluirExclusoes();
ok($conta('customers/delete.json') === $nAntes + 1 && str_contains($x, 'revogada') && Clientes::vinculado(41) === 410, 'R33-01: revogação no meio do lote vale para os seguintes');
Clientes::esquecer(41);
$rotas['customers/delete.json'] = [200, 'true'];
Clientes::anotarExclusao(4, false);
ok(str_contains($c->concluirExclusoes(), 'só o vínculo') && Clientes::vinculado(4) === null, 'R11-02: desligado, só o vínculo sai');
Manager::table(Clientes::TABELA)->insert(['cliente' => 4, 'customer' => 400, 'conta' => '1']);
ok($c->concluirExclusoes() === '' && Clientes::vinculado(4) === 400, 'R11-02: sem anotação, a decisão é do administrador');
ob_start();
seixastecrc_executar($api, 'cliente_excluir', ['itens' => [seixastecrc_marca('4', Clientes::orfaos()[4])], 'confirmo' => '1']);
ok(str_contains(ob_get_clean(), 'conta excluída'), 'R4-05: exclusão pode ser repetida');
ok($ultima('customers/delete')['customer-id'] === '400' && Clientes::vinculado(4) === null, 'gancho: exclusão');
foreach (['sinc_clientes', 'excluir_clientes'] as $x) conf($x, '');

Manager::table(Importacoes::TABELA)->insert(['chave' => 'pedido:900', 'tentativa' => 'a', 'dados' => '{}', 'ordem' => 100]);
$m = seixastecrc_marca('pedido:900', Importacoes::abertas()['pedido:900']);
Manager::table(Importacoes::TABELA)->update(['tentativa' => 'b']);
ob_start();
seixastecrc_executar($api, 'importacao_descartar', ['itens' => [$m], 'confirmo' => '1']);
ok(str_contains(ob_get_clean(), 'os dados mudaram') && count(Importacoes::abertas()) === 1, 'R2-12: tela antiga não descarta outra tentativa');
Manager::table('tblhosting')->insert(['id' => 900, 'orderid' => 100, 'userid' => 1, 'packageid' => 501, 'domain' => 'aberta.com', 'domainstatus' => 'Active']);
$descarta = function () use ($api) {
    ob_start();
    seixastecrc_executar($api, 'importacao_descartar', ['itens' => [seixastecrc_marca('pedido:900', Importacoes::abertas()['pedido:900'])], 'confirmo' => '1']);
    return ob_get_clean();
};
ok(str_contains($descarta(), 'continua em aberto no WHMCS') && count(Importacoes::abertas()) === 1, 'R31-02: item ativo impede o descarte');
Manager::table('tblhosting')->where('id', 900)->update(['domainstatus' => 'Cancelled']);
ok(str_contains($descarta(), 'descartado') && !Importacoes::abertas(), 'R31-02: item cancelado libera o descarte');
Manager::table('tblhosting')->where('id', 900)->delete();

// A execução parou depois do AddOrder e antes de anotar o item: só os dados da importação permitem achá-lo.
foreach (['pedido:900' => ['tblhosting', 'domainstatus', ['o' => ['cliente' => 1, 'dominio' => 'aberta.com'], 'produto' => 501, 'ultimo' => 899]],
    'dominio:aberta.com' => ['tbldomains', 'status', ['d' => ['cliente' => 1, 'dominio' => 'aberta.com'], 'ultimo' => 899]]] as $chave => [$tabela, $situacao, $dados]) {
    $item = ['userid' => 1, 'domain' => 'aberta.com', $situacao => 'Pending'] + ($tabela === 'tblhosting' ? ['packageid' => 500] : []);
    Manager::table($tabela)->insert(['id' => 850] + $item); // anterior à importação
    Manager::table($tabela)->insert(['id' => 900] + $item);
    Manager::table(Importacoes::TABELA)->insert(['chave' => $chave, 'tentativa' => 'a', 'dados' => json_encode($dados)]);
    falha(fn() => Importacoes::descartarRemovida($chave), 'item #900', "R32-02: $chave sem o item anotado");
    Manager::table($tabela)->where('id', 900)->delete();
    Importacoes::descartarRemovida($chave);
    ok(!Importacoes::abertas(), "R32-02: $chave liberada sem o item");
    Manager::table($tabela)->where('id', 850)->delete();
}

$antiga = seixastecrc_marca('5-300', $c->comparar()['confirmar']['5-300']);
Manager::table('tblclients')->where('id', 5)->update(['firstname' => 'Outra']);
ob_start();
seixastecrc_executar($api, 'cliente_vincular', ['itens' => [$antiga]]);
ok(str_contains(ob_get_clean(), 'os dados mudaram'), 'R3-12: cadastro alterado depois da tela');
Manager::table('tbldomains')->insert(['id' => 5, 'userid' => 1, 'domain' => 'some.com', 'registrar' => 'resellerclub', 'status' => 'Pending Transfer']);
$busca = $rotas['domains/search.json'];
$rotas['domains/search.json'] = ['recsindb' => '0'];
$h = $tela('dominios');
ok(str_contains($h, 'some.com') && !str_contains($h, 'value="sem pedido'), 'R3-13: transferência sem pedido não é selecionável');
$rotas['domains/search.json'] = $busca;
Manager::table('tbldomains')->where('id', 5)->delete();
Manager::table(Clientes::TABELA)->where('cliente', 1)->update(['conta' => '1 (teste)']);
falha(fn() => Api::doWhmcs(), 'Nada é enviado', 'R3-08: vínculos de outra revenda bloqueiam');
Manager::table(Clientes::TABELA)->where('cliente', 1)->update(['conta' => '1']);
ok(Api::doWhmcs()->conta() === '1', 'R3-08: mesma revenda segue');

// ---- Módulo de servidor ----
require "$raiz/servers/seixastecrc/seixastecrc.php";
$rotas['eelite/us/dns-record.json'] = [['type' => 'MX', 'host' => 'novo.com', 'value' => 'mx.ex.com']];
$rotas['orders/suspend.json'] = ['status' => 'Success'];
Manager::table('tblhostingconfigoptions')->insert(['relid' => 10, 'configid' => 901, 'qty' => 3]);
Manager::table(Pedidos::TABELA)->where('servico', 10)->update(['contas' => 5]);
ok(seixastecrc_SuspendAccount($e) === 'success' && str_contains(seixastecrc_Renew($e), 'Nenhuma fatura paga'), 'módulo: sucesso e erro em texto');
$fatura(20);
$rotas['eelite/us/renew.json'] = [504, ''];
ok(seixastecrc_Renew($e) !== 'success' && str_contains($tela('servicos'), 'Operações sem confirmação'), 'módulo: pendência aparece na tela');
ob_start();
seixastecrc_executar($api, 'operacao_liberar', ['itens' => [$pend()]]);
ok(str_contains(ob_get_clean(), 'Marque a confirmação') && count(Pedidos::pendentes()) === 1, 'tela: liberar exige confirmação');
ob_start();
seixastecrc_executar($api, 'operacao_liberar', ['itens' => [$pend()], 'confirmo' => '1']);
ok(str_contains(ob_get_clean(), 'operação resolvida') && !Pedidos::pendentes(), 'tela: libera');
$comum = $rotas['eelite/us/delete.json'];
$rotas['eelite/us/delete.json'] = $marcador;
$log = [];
$devolvido = seixastecrc_TerminateAccount($e);
ok(str_contains($devolvido, 'HTTP 500. Campos recebidos: status, message.') && !str_contains($devolvido . implode("\n", preg_grep('/^SeixasTec/', $log)), 'MARCADOR') && Pedidos::pendentes(), 'módulo: texto da API não volta ao WHMCS nem vai ao log');
$ped->resolver($pend(), false);
$rotas['eelite/us/delete.json'] = $comum;
$_SERVER['REMOTE_ADDR'] = '1.2.3.4';
$ocupada = true;
ok(str_contains(seixastecrc_SuspendAccount($e), 'em andamento'), 'R2-01: uma execução por serviço');
$ocupada = false;
ok(array_sum($travas) === 0, 'travas liberadas');
$usuario = null;
$ca = seixastecrc_ClientArea($e);
ok($ca['vars']['registros'][0]['type'] === 'MX' && seixastecrc_ClientArea(['serviceid' => 999])['vars']['indisponivel'], 'módulo: área do cliente');
ok(isset(seixastecrc_AdminServicesTabFields($e)['Pedido na ResellerClub']) && isset(seixastecrc_ConfigOptions()['Produto']), 'módulo: ficha');
// O acesso único nativo exige servidor associado ("Server ID not found."): nada do módulo pode depender dele.
$tpl = file_get_contents("$raiz/servers/seixastecrc/templates/clientarea.tpl");
ok(!str_contains($tpl, 'dosinglesignon') && !function_exists('seixastecrc_ServiceSingleSignOn') && !isset(seixastecrc_MetaData()['ServiceSingleSignOnLabel']), 'painel: sem o acesso único nativo');
ok(preg_match('/<form method="post" action="clientarea\.php\?action=productdetails".*?<\/form>/s', $tpl, $form) === 1, 'painel: botão envia POST');
preg_match_all('/name="(\w+)" value="([^"]+)"/', $form[0], $campos);
ok(array_combine($campos[1], $campos[2]) === ['id' => '{$servico}', 'modop' => 'custom', 'a' => 'painel'] && $ca['vars']['servico'] === 10, 'R7-09: botão chama a função do módulo');
ok(str_contains($form[0], '{$campo_token nofilter}') && $ca['vars']['campo_token'] === generate_token(), 'painel: botão leva o token do WHMCS');
ok(in_array($campos[2][2], seixastecrc_ClientAreaAllowedFunctions(), true) && function_exists("seixastecrc_{$campos[2][2]}"), 'painel: função liberada ao cliente');
ok(is_file("$raiz/servers/seixastecrc/{$ca['templatefile']}.tpl"), 'módulo: modelo existe');

// ---- Contas de e-mail na área do cliente ----
// Formato da listagem e da página além do fim vistos na API real. PRESUMIDOS: a situação "SUSPENDED", o envelope das respostas de escrita e o campo "newPassword".
$remotas = [];
$zerar = function () use (&$remotas) {
    $caixa = fn($u, $st) => ['emailAddress' => "$u@novo.com", 'internalForwards' => "$u@interno.mailhostbox.com", 'domainName' => 'novo.com', 'firstName' => 'Ana', 'lastName' => 'Souza', 'quotaLimit' => 2097152, 'quotaUsed' => 524288, 'percentageQuotaUsage' => 25, 'status' => $st, 'accountType' => 'POP_WITHOUT_AUTORESPONDER', 'accountSettings' => ['webmailUrl' => 'http://webmail.novo.com'], 'languageCode' => 'en'];
    $enc = fn($u, $d) => ['emailAddress' => "$u@novo.com", 'adminForwards' => $d, 'domainName' => 'novo.com', 'quotaLimit' => 2097152, 'quotaUsed' => 0, 'status' => 'ACTIVE', 'accountType' => 'FORWARD_ONLY'];
    $remotas = [$caixa('ana', 'ACTIVE'), $caixa('beto', 'SUSPENDED'), $enc('vendas', 'x@ex.com,y@ex.com'), $enc('so', 'x@ex.com')];
};
$zerar();
$listagem = $rotas['mail/users/search.json'] = function ($q) use (&$remotas) { parse_str($q, $x); return ['response' => $x['page-no'] == 1 ? ['status' => 'SUCCESS', 'users' => $remotas] : ['status' => 'SUCCESS', 'message' => 'No Records found', 'users' => []]]; };
foreach (['add', 'add-forward-only-account', 'suspend', 'unsuspend', 'delete', 'change-password', 'add-admin-forwards', 'delete-admin-forwards'] as $x) $rotas["mail/user/$x.json"] = ['response' => ['status' => 'SUCCESS']];
$rotas['mail/user/reset-password.json'] = ['response' => ['status' => 'SUCCESS', 'newPassword' => 'Nova<&"9']];
Manager::table('tblhosting')->where('id', 10)->update(['domainstatus' => 'Active']);
$contratadas = Pedidos::vinculo(10)->contas;
$vagas = fn($q) => Manager::table(Pedidos::TABELA)->where('servico', 10)->update(['contas' => $q]);
$c = $e + ['clientsdetails' => ['email' => 'ana@ex.com', 'country' => 'BR']];
$usuario = (object) ['id' => 7];
$pararNoRedirecionamento = true;
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['token' => 't'];
/** Envia o formulário e devolve [aviso, chamadas de escrita, página, log novo]. */
$enviar = function (array $campos, ?array $p = null) use (&$c, &$corpo, &$chamadas, &$log, &$cabecalhos) {
    $id = ($p ?? $c)['serviceid'];
    $campos += ['chave' => Contas::chave($id)];
    $corpo = http_build_query($campos);
    [$i, $l, $cabecalhos, $pagina] = [count($chamadas), count($log), [], null];
    unset($_SESSION['seixastecrc_aviso']);
    try { $pagina = seixastecrc_email($p ?? $c); } catch (LogicException) { ok(end($cabecalhos) === ['Location: clientarea.php?action=productdetails&id=' . $id, 303], 'contas: volta à página do serviço'); }
    return [$_SESSION['seixastecrc_aviso'][$id] ?? null, array_values(array_filter(array_slice($chamadas, $i), fn($x) => $x[0] === 'POST')), $pagina, implode("\n", array_slice($log, $l))];
};
$envia = function (array $campos, string $metodo, array $params, string $nome) use ($enviar) {
    [$aviso, $posts, , $novo] = $enviar($campos);
    ok($aviso[0] === 'success' && count($posts) === 1 && $posts[0][1] === "mail/user/$metodo.json", "contas: $nome (" . json_encode($aviso, JSON_UNESCAPED_UNICODE) . " $novo)");
    parse_str($posts[0][2], $q);
    unset($q['auth-userid'], $q['api-key']);
    ok($q == ['order-id' => '900'] + $params, "contas, parâmetros: $nome");
    ok(str_contains($novo, 'usuário #7 conseguiu') && str_contains($novo, " {$params['email']} no serviço #10."), "contas, Activity Log: $nome");
    return $novo;
};
$nega = function (array $campos, string $trecho, string $nome, ?array $p = null) use ($enviar) {
    [$aviso, $posts, $pagina, $novo] = $enviar($campos, $p);
    ok(!$posts && $pagina === null && $aviso[0] === 'danger' && str_contains($aviso[1] . $novo, $trecho), "contas, recusa: $nome (" . json_encode($aviso, JSON_UNESCAPED_UNICODE) . " $novo)");
    return $aviso[1];
};

// Listagem
$vagas(3);
$lista = seixastecrc_ClientArea($c)['vars'];
ok($lista['email']['estado'] === 'ok' && $lista['email']['caixas'] === 2 && $lista['email']['limite'] === 3 && !$lista['painel'], 'contas: encaminhamento não ocupa vaga e o botão do painel sai');
$por = array_column($lista['email']['contas'], null, 'email');
ok($por['ana@novo.com']['espaco'] === '512 MB de 2 GB (25%)' && $por['ana@novo.com']['webmail'] === 'http://webmail.novo.com' && $por['beto@novo.com']['situacao'] === 'Suspensa', 'contas: espaço, webmail e situação');
ok($por['vendas@novo.com']['destinos'] === ['x@ex.com', 'y@ex.com'] && !$por['vendas@novo.com']['caixa'] && !str_contains(json_encode($lista), 'mailhostbox'), 'contas: destinos visíveis e endereço interno oculto');
ok(seixastecrc_ClientArea($hosp)['vars']['painel'] === true && seixastecrc_ClientArea($hosp)['vars']['email'] === null, 'hospedagem: painel continua e não há lista de contas');
$remotas[0]['accountSettings']['webmailUrl'] = 'javascript:alert(1)';
ok(array_column(seixastecrc_ClientArea($c)['vars']['email']['contas'], 'webmail', 'email')['ana@novo.com'] === '', 'contas: webmail só com http ou https');
foreach (['outro domínio' => ['emailAddress' => 'ana@outro.com'], 'repetida' => ['emailAddress' => 'BETO@novo.com'], 'sem tipo' => ['accountType' => null]] as $nome => $troca) {
    $zerar();
    $remotas[0] = $troca + $remotas[0];
    $v = seixastecrc_ClientArea($c)['vars'];
    ok($v['email'] === ['estado' => 'falha'] && $v['registros'] && $v['expira'], "contas: lista inválida ($nome) não esconde DNS nem vencimento");
    $nega(['operacao' => 'reativar', 'email' => 'beto@novo.com'], 'registro inválido', "lista inválida: $nome");
}
$zerar();
$rotas['mail/users/search.json'] = ['response' => ['status' => 'ERROR', 'message' => 'x']];
ok(seixastecrc_ClientArea($c)['vars']['email'] === ['estado' => 'falha'], 'contas: erro no envelope é falha');
$rotas['mail/users/search.json'] = $listagem;
// Só encerra a leitura a resposta real da página além do fim. PRESUMIDO: pedido sem contas responde igual já na primeira página.
$ok = ['status' => 'SUCCESS'];
$vazia = $ok + ['message' => 'No Records found', 'users' => []];
$paginas = fn(...$p) => function ($q) use ($p, $vazia) { parse_str($q, $x); return ['response' => $p[$x['page-no'] - 1] ?? $vazia]; };
$nova = ['operacao' => 'criar', 'nome_conta' => ' Carla ', 'nome' => 'Carla', 'sobrenome' => 'Dias', 'email_aviso' => 'c@ex.com', 'senha' => 'Se&nha<1>"', 'senha_repetida' => 'Se&nha<1>"'];
[$p1, $p2] = [$ok + ['users' => [$remotas[0], $remotas[2]]], $ok + ['users' => [$remotas[1], $remotas[3]]]];
foreach ([
    'vazio sem mensagem' => $ok + ['users' => []], 'objeto vazio sem mensagem' => $ok + ['users' => (object) []], 'vazio com outra mensagem' => ['message' => 'No Record Found'] + $vazia, 'vazio com mensagem em outra caixa' => ['message' => 'No records found'] + $vazia,
    'ausente' => $ok, 'ausente com a mensagem' => $ok + ['message' => 'No Records found'], 'ausente com "No Record Found"' => $ok + ['message' => 'No Record Found'], 'null' => $ok + ['users' => null], 'null com a mensagem' => ['users' => null] + $vazia,
    'texto' => $ok + ['users' => 'x'], 'objeto com nomes' => $ok + ['users' => ['a' => $remotas[1]]], 'vazio sem sucesso' => ['status' => 'PENDING'] + $vazia, 'vazio sem situação' => array_diff_key($vazia, $ok),
] as $nome => $r) {
    foreach (['primeira' => $paginas($r), 'segunda' => $paginas($p1, $r)] as $qual => $rotas['mail/users/search.json']) {
        $v = seixastecrc_ClientArea($c)['vars'];
        ok($v['email'] === ['estado' => 'falha'] && $v['registros'] && $v['expira'], "contas: users $nome na $qual página mostra a lista como indisponível, com DNS e vencimento");
        $nega($nova, 'formato inesperado', "criar com users $nome na $qual página");
        $nega(['operacao' => 'suspender', 'email' => 'ana@novo.com'], 'formato inesperado', "suspender com users $nome na $qual página");
    }
}
$rotas['mail/users/search.json'] = $paginas($p1, $p2);
$v = seixastecrc_ClientArea($c)['vars']['email'];
ok(array_column($v['contas'], 'email') === ['ana@novo.com', 'beto@novo.com', 'so@novo.com', 'vendas@novo.com'] && $v['caixas'] === 2, 'contas: duas páginas curtas somam');
$vagas(2);
$nega($nova, 'contrate mais caixas', 'caixa da segunda página ocupa vaga');
$vagas(3);
$rotas['mail/users/search.json'] = $paginas($p1, $p1);
$nega($nova, 'repetido', 'mesma página devolvida de novo');
$rotas['mail/users/search.json'] = $paginas();
$v = seixastecrc_ClientArea($c)['vars']['email'];
ok($v['estado'] === 'ok' && $v['contas'] === [] && $v['caixas'] === 0 && $enviar($nova)[0][0] === 'success', 'contas: pedido vazio permite criar a primeira caixa');
$rotas['mail/users/search.json'] = $listagem;
$usuario = (object) ['id' => 8];
$total = count($chamadas);
ok(seixastecrc_ClientArea($c)['vars']['email'] === ['estado' => 'restrito'] && !str_contains(json_encode(array_slice($chamadas, $total)), 'mail\/'), 'contas: convidado não vê nem consulta a lista');
$usuario = (object) ['id' => 7];

// Cada ação
$nova = ['operacao' => 'criar', 'nome_conta' => ' Carla ', 'nome' => 'Carla', 'sobrenome' => 'Dias', 'email_aviso' => 'c@ex.com', 'senha' => 'Se&nha<1>"', 'senha_repetida' => 'Se&nha<1>"'];
$novo = $envia($nova, 'add', ['email' => 'carla@novo.com', 'passwd' => 'Se&nha<1>"', 'notification-email' => 'c@ex.com', 'first-name' => 'Carla', 'last-name' => 'Dias', 'country-code' => 'BR', 'language-code' => 'pt_BR'], 'criar caixa');
ok(!str_contains($novo . json_encode($_SESSION), 'nha<1') && !str_contains($novo, 'nha\u003C'), 'contas: senha enviada fora do log e da sessão');
$envia(['operacao' => 'encaminhar', 'nome_conta' => 'sac', 'destinos' => 'a@ex.com, B@ex.com;a@ex.com'], 'add-forward-only-account', ['email' => 'sac@novo.com', 'forwards' => 'a@ex.com,b@ex.com'], 'criar encaminhamento');
$troca = ['operacao' => 'trocar', 'email' => 'ana@novo.com', 'senha_atual' => 'Velha%1', 'senha' => 'Outra+2', 'senha_repetida' => 'Outra+2'];
$novo = $envia($troca, 'change-password', ['email' => 'ana@novo.com', 'old-passwd' => 'Velha%1', 'new-passwd' => 'Outra+2'], 'trocar senha');
ok(!preg_match('/Velha|Outra/', $novo . json_encode($_SESSION)), 'contas: senha atual e nova fora do log e da sessão');
$envia(['operacao' => 'suspender', 'email' => 'ana@novo.com'], 'suspend', ['email' => 'ana@novo.com'], 'suspender');
$envia(['operacao' => 'reativar', 'email' => 'beto@novo.com'], 'unsuspend', ['email' => 'beto@novo.com'], 'reativar');
$envia(['operacao' => 'excluir', 'email' => 'ana@novo.com', 'confirmacao' => ' Ana@novo.com '], 'delete', ['email' => 'ana@novo.com'], 'excluir');
$envia(['operacao' => 'adicionar', 'email' => 'vendas@novo.com', 'destinos' => 'x@ex.com, z@ex.com'], 'add-admin-forwards', ['email' => 'vendas@novo.com', 'forwards' => 'z@ex.com'], 'adicionar só o destino que falta');
$envia(['operacao' => 'remover', 'email' => 'vendas@novo.com', 'destino' => 'y@ex.com'], 'delete-admin-forwards', ['email' => 'vendas@novo.com', 'forwards' => 'y@ex.com'], 'remover destino');
$redefinir = ['operacao' => 'redefinir', 'email' => 'ana@novo.com'];
[$aviso, $posts, $pagina, $novo] = $enviar($redefinir);
ok($pagina['vars']['senha_nova'] === 'Nova<&"9' && $aviso === null && count($posts) === 1 && $cabecalhos === [['Cache-Control: no-store', 0]], 'contas: senha redefinida aparece na resposta, sem cache');
ok(!str_contains($novo . json_encode($_SESSION), 'Nova') && str_contains($novo, 'resposta omitida') && is_file("$raiz/servers/seixastecrc/{$pagina['templatefile']}.tpl"), 'contas: senha devolvida fora do Module Log, do Activity Log e da sessão');
$reset = $rotas['mail/user/reset-password.json'];
foreach (['newPassword', 'new-password', 'new_passwd', 'password', 'passwd'] as $nome) {
    $rotas['mail/user/reset-password.json'] = ['response' => ['status' => 'SUCCESS', $nome => 'Nova1', 'oldPassword' => 'x', 'passwordExpiresIn' => '3600']];
    ok(($enviar($redefinir)[2]['vars']['senha_nova'] ?? null) === 'Nova1', "contas: senha no campo $nome");
}
foreach ([
    'status' => ['status' => 'SUCCESS'], 'password, newPassword' => ['status' => 'SUCCESS', 'password' => 'Nova1', 'newPassword' => 'Nova2'], 'passwordExpiresIn' => ['status' => 'SUCCESS', 'passwordExpiresIn' => 3600],
    'passwordPolicy' => ['status' => 'SUCCESS', 'passwordPolicy' => 'Nova1'], 'newPassword' => ['status' => 'SUCCESS', 'newPassword' => 48213377], 'user, user.newPassword' => ['status' => 'SUCCESS', 'user' => ['newPassword' => 'Nova1']], 'status, password' => ['status' => 'SUCCESS', 'password' => ' '], 'status, ?' => ['status' => 'SUCCESS', 'Nova#1' => 'x'],
] as $campos => $r) {
    $rotas['mail/user/reset-password.json'] = ['response' => $r];
    [$aviso, , $pagina, $novo] = $enviar($redefinir);
    ok($pagina === null && $aviso[0] === 'warning' && !preg_match('/Nova|3600|48213377/', $novo . json_encode($_SESSION)), "contas: senha não reconhecida na resposta não é adivinhada ($campos)");
    ok(preg_match('/Campos recebidos: (.*)\.$/m', $novo, $m) === 1 && str_contains($m[1], $campos), "contas: só os nomes dos campos vão para o log ($campos)");
}
$rotas['mail/user/reset-password.json'] = ['response' => ['newPassword' => 'Nova1']];
[$aviso, , $pagina, $novo] = $enviar($redefinir);
ok($pagina === null && str_contains($aviso[1], 'confira a lista') && str_contains($novo, 'Campos recebidos: newPassword.') && !str_contains($novo . json_encode([$aviso, $_SESSION]), 'Nova1'), 'contas: redefinição sem situação é incerta e registra só os nomes');
$rotas['mail/user/reset-password.json'] = $reset;
$admin = (object) ['id' => 4];
ok(str_contains($enviar(['operacao' => 'suspender', 'email' => 'ana@novo.com'])[3], 'usuário #7 (administrador #4 como cliente)'), 'contas: administrador identificado no log');
$admin = null;

// O Activity Log mostra a conta operada, mesmo com campo de outra ação no envio
$envia(['email' => 'ana@novo.com'] + $nova, 'add', ['email' => 'carla@novo.com', 'passwd' => 'Se&nha<1>"', 'notification-email' => 'c@ex.com', 'first-name' => 'Carla', 'last-name' => 'Dias', 'country-code' => 'BR', 'language-code' => 'pt_BR'], 'criar com campo extra');
$envia(['operacao' => 'suspender', 'email' => ' ANA@novo.com', 'nome_conta' => 'beto'], 'suspend', ['email' => 'ana@novo.com'], 'suspender com campo extra');
foreach ([[['nome_conta' => 'beto', 'email' => 'ana@novo.com'] + $nova, 'criar a caixa beto no', 'ana@'], [['operacao' => 'suspender', 'email' => 'zeca@novo.com', 'nome_conta' => 'ana'], 'suspender zeca@novo.com no', 'suspender ana'], [['operacao' => 'suspender', 'email' => 'a!na@novo.com'], 'suspender a?na@novo.com no', ' ana@']] as [$campos, $certo, $errado]) {
    $novo = $enviar($campos)[3];
    ok(str_contains($novo, "não conseguiu $certo") && !str_contains(strstr($novo, 'não conseguiu'), $errado), "contas, Activity Log da recusa: $certo");
}

// Recusas de dados
$s = ['operacao' => 'suspender', 'email' => 'ana@novo.com'];
$nega(['operacao' => 'comprar'] + $s, 'Ação desconhecida', 'operação desconhecida');
$nega(['email' => 'zeca@novo.com'] + $s, 'não existe mais', 'conta fora da lista');
$nega(['email' => 'ana@outro.com'] + $s, 'não existe mais', 'conta de outro domínio');
$nega(['email' => ['ana@novo.com']] + $s, 'campo inválido', 'campo em lista');
$nega(['email' => 'beto@novo.com'] + $s, 'não está ativa', 'suspender conta suspensa');
$nega(['operacao' => 'reativar'] + $s, 'não está suspensa', 'reativar conta ativa');
$nega(['operacao' => 'excluir', 'confirmacao' => 'ana'] + $s, 'não é o da conta', 'excluir sem o endereço completo');
$nega(['operacao' => 'excluir'] + $s, 'não é o da conta', 'excluir sem confirmar');
$nega(['operacao' => 'redefinir', 'email' => 'so@novo.com'], 'não tem senha', 'senha de encaminhamento');
$nega(['senha_atual' => ''] + $troca, 'senha atual', 'troca sem a atual');
$nega(['senha_repetida' => 'x'] + $troca, 'diferentes', 'senhas diferentes');
foreach (['' => 'ao menos um', 'invalido' => 'não é um endereço', 'vendas@novo.com' => 'para ela mesma', 'x@ex.com' => 'já estão'] as $d => $motivo) $nega(['operacao' => 'adicionar', 'email' => 'vendas@novo.com', 'destinos' => $d], $motivo, "destino \"$d\"");
$nega(['operacao' => 'remover', 'email' => 'vendas@novo.com', 'destino' => 'q@ex.com'], 'não está mais na conta', 'remover destino ausente');
$nega(['operacao' => 'remover', 'email' => 'so@novo.com', 'destino' => 'x@ex.com'], 'único destino', 'remover o último destino');
$nega(['nome_conta' => 'ana'] + $nova, 'já existe', 'criar conta repetida');
foreach (['', 'a@b', 'joão', '.x', "x\ny"] as $x) $nega(['nome_conta' => $x] + $nova, 'inválido', 'nome ' . json_encode($x));
$nega(['sobrenome' => ' '] + $nova, 'Preencha', 'sem sobrenome');
$nega(['email_aviso' => 'x'] + $nova, 'avisos não é válido', 'e-mail de aviso');
$nega($nova, 'país', 'cadastro sem país', ['clientsdetails' => []] + $c);
$vagas(2);
$nega($nova, 'contrate mais caixas', 'sem vaga não cria nem compra');
$vagas(null);
$nega($nova, 'não está registrada', 'quantidade contratada desconhecida');
$vagas(3);
Manager::table(Pedidos::TABELA)->where('servico', 10)->update(['operacao' => '{}']);
$nega($nova, 'operação sem confirmação', 'criar com compra pendente');
Manager::table(Pedidos::TABELA)->where('servico', 10)->update(['operacao' => null]);

// Recusas de acesso
$_SERVER['REQUEST_METHOD'] = 'GET';
$nega($s, 'não veio do botão', 'GET');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = [];
$nega($s, 'token inválido', 'sem token');
$_POST = ['token' => 't'];
foreach ([8 => 'não confirmou o usuário #8', 9 => 'not associated'] as $id => $motivo) {
    $usuario = (object) ['id' => $id];
    ok(!str_contains($nega($s, $motivo, "usuário #$id"), $motivo), 'contas: motivo interno não aparece ao cliente');
}
$usuario = (object) ['id' => 7];
$situar = fn($st) => Manager::table('tblhosting')->where('id', 10)->update(['domainstatus' => $st]);
$situar('Suspended');
$nega($s, 'não está ativo', 'serviço suspenso');
ok(seixastecrc_ClientArea(['status' => 'Suspended'] + $c)['vars']['email'] === null, 'contas: serviço suspenso não mostra a lista');
$situar('Active');
$nega($s, 'não é de e-mail', 'serviço de hospedagem', $hosp);
$donos[900] = 300;
$nega($s, 'não está mais na conta', 'pedido em outra conta remota');
unset($donos[900]);
$i = count($chamadas);
$enviar(['order-id' => '901', 'pedido' => '901'] + $s);
ok(!str_contains(json_encode(array_slice($chamadas, $i)), '901'), 'contas: pedido do formulário é ignorado');
foreach (['não está ativo' => fn() => $situar('Suspended'), 'vínculo do serviço mudou' => fn() => $vagas(4)] as $motivo => $mudar) {
    $rotas['mail/users/search.json'] = function ($q) use ($mudar, $listagem) { $mudar(); return $listagem($q); };
    $nega($s, $motivo, "$motivo durante a consulta");
    $situar('Active');
    $vagas(3);
}
$rotas['mail/users/search.json'] = $listagem;
$ocupada = true;
$nega($s, 'em andamento', 'outra operação no mesmo serviço');
$ocupada = false;
ok(array_sum($travas) === 0, 'contas: travas liberadas');
$chave = Contas::chave(10);
ok($enviar(['chave' => $chave] + $s)[0][0] === 'success', 'contas: primeiro envio');
$nega(['chave' => $chave] + $s, 'já foi enviado', 'recarregar não repete a ação');
$nega(['chave' => Contas::chave(14)] + $s, 'já foi enviado', 'chave de outro serviço');

// Respostas da ResellerClub às escritas
foreach ([
    [[500, '{"status":"ERROR","message":"motivo interno"}'], 'confira a lista antes'], [[200, ''], 'confira a lista antes'], [['response' => ['status' => 'ESTRANHO']], 'confira a lista antes'],
    [[400, '{"status":"ERROR","message":"motivo interno"}'], 'recusou a ação'], [['response' => ['status' => 'FAILURE', 'message' => 'motivo interno']], 'recusou a ação'],
] as [$r, $texto]) {
    $rotas['mail/user/suspend.json'] = $r;
    [$aviso, $posts, , $novo] = $enviar($s);
    ok($aviso[0] === 'danger' && str_contains($aviso[1], $texto) && !str_contains($aviso[1], 'interno') && count($posts) === 1 && str_contains($novo, 'não conseguiu suspender'), 'contas: escrita respondida com ' . json_encode($r) . ' não é repetida');
}
// Resposta real de mail/user/add.json em domínio sem SPF; a senha é acrescentada para provar que o texto recebido não passa.
$addAntes = $rotas['mail/user/add.json'];
foreach (['', ' Se&nha<1>"'] as $extra) {
    $rotas['mail/user/add.json'] = ['response' => ['status' => 'FAILURE', 'message' => 'Please verify domain ownership by adding spf records to your DNS.' . $extra, 'errorCode' => 'unknown exception']];
    [$aviso, $posts, , $novo] = $enviar($nova);
    ok($aviso[0] === 'danger' && str_contains($aviso[1], 'novo.com ainda não foi confirmado') && str_contains($aviso[1], 'registro TXT (SPF)') && str_contains($aviso[1], 'propagação') && !str_contains($aviso[1], 'senha') && count($posts) === 1, 'contas: sem SPF, o cliente lê o motivo certo');
    ok(str_contains($novo, 'falta o registro SPF') && !preg_match('/nha<1|verify domain/', $novo . json_encode([$aviso, $_SESSION])), 'contas: sem SPF, texto da API e senha não vazam');
}
foreach ([['response' => ['status' => 'FAILURE', 'message' => 'Password is weak', 'errorCode' => 'x']], [400, '{"status":"ERROR","message":"x"}']] as $rotas['mail/user/add.json']) ok(str_contains($enviar($nova)[0][1], 'pode precisar ser mais forte'), 'contas: outra recusa ao criar segue genérica');
$rotas['mail/user/add.json'] = [500, '{"status":"ERROR","message":"Please verify domain ownership"}'];
ok(str_contains($enviar($nova)[0][1], 'confira a lista antes'), 'contas: HTTP 500 continua incerto, mesmo com esse texto');
$rotas['mail/user/add.json'] = $addAntes;
$rotas['mail/user/change-password.json'] = [400, '{"status":"ERROR","message":"senha Velha%1 ruim"}'];
[$aviso, , , $novo] = $enviar($troca);
ok(str_contains($aviso[1], 'recusou') && !preg_match('/Velha|Outra/', $novo . json_encode([$aviso, $_SESSION])), 'contas: erro da API não vaza a senha');

$_SESSION['seixastecrc_aviso'][10] = ['success', 'feito'];
ok(seixastecrc_ClientArea($c)['vars']['aviso'] === ['success', 'feito'] && seixastecrc_ClientArea($c)['vars']['aviso'] === null, 'contas: aviso aparece uma vez');

// Menu do serviço
foreach ([10 => ['Change Password'], 14 => []] as $id => $fora) {
    Menu::$servico = (object) ['id' => $id];
    $m = new class { public array $fora = []; function getChild($x) { return $x === 'Service Details Actions' ? $this : null; } function removeChild($x) { $this->fora[] = $x; } };
    $hooks['ClientAreaPrimarySidebar']($m);
    ok($m->fora === $fora, "menu do serviço #$id");
}
$antes = count($log);
$hooks['ClientAreaPrimarySidebar'](new class { function getChild($x) { return null; } });
ok(count($log) === $antes, 'menu: página sem as ações do serviço');
ok(in_array('email', seixastecrc_ClientAreaAllowedFunctions(), true), 'contas: função liberada ao cliente');
$pararNoRedirecionamento = false;
$vagas($contratadas);

// Recusas do painel: mensagem amigável, motivo no Activity Log, nenhum token pedido e nenhum redirecionamento.
$cabecalhos = [];
$usuario = (object) ['id' => 7];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['token' => 't'];
$recusa = function (string $motivo, string $nome, array $p) use (&$log, &$chamadas, &$cabecalhos) {
    $antes = count($log);
    $pedidos = count($chamadas);
    $r = seixastecrc_painel($p);
    $novas = json_encode(array_slice($chamadas, $pedidos));
    ok(str_starts_with($r, 'Não foi possível abrir o painel agora') && !$cabecalhos && !str_contains($novas, 'generate-login-token'), "painel recusado: $nome");
    ok(str_contains(implode('', array_slice($log, $antes)), $motivo), "painel, motivo no log: $nome");
};
$_SERVER['REQUEST_METHOD'] = 'GET';
$recusa('não veio do botão', 'GET', $hosp);
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = [];
$recusa('token inválido', 'sem token', $hosp);
$_POST = ['token' => 't'];
$recusa('gerenciado na página do serviço', 'serviço de e-mail', $e);
$usuario = null;
$recusa('Nenhum usuário', 'sem usuário logado', $hosp);
$usuario = (object) ['id' => 8];
ok(in_array('productsso', localAPI('GetUserPermissions', ['user_id' => 8, 'client_id' => 1])['permissions'], true), 'painel: o convidado do teste tem productsso');
$recusa('não confirmou o usuário #8 como titular', 'convidado com productsso', $hosp);
$usuario = (object) ['id' => 9];
$recusa('not associated', 'titular de outro cliente', $hosp);
$usuario = (object) ['id' => 7];
foreach (['is_owner', 'user_id', 'client_id'] as $campo) {
    $semNaPermissao = [$campo];
    $recusa('não confirmou', "resposta sem $campo", $hosp);
}
$semNaPermissao = [];
foreach ([['is_owner' => 1], ['user_id' => 8], ['client_id' => 2]] as $trocarNaPermissao) {
    $recusa('não confirmou', 'resposta com ' . json_encode($trocarNaPermissao), $hosp);
}
$trocarNaPermissao = [];
Manager::table('tblhosting')->where('id', 14)->update(['domainstatus' => 'Suspended']);
$recusa('não está ativo', 'serviço suspenso', $hosp);
Manager::table('tblhosting')->where('id', 14)->update(['domainstatus' => 'Active']);
$recusa('sem vínculo', 'serviço sem vínculo', ['serviceid' => 999] + $hosp);

// Sucesso, por último: o módulo redireciona e encerra a requisição, sem devolver nada ao WHMCS.
$retornou = false;
register_shutdown_function(function () use (&$n, &$log, &$cabecalhos, &$retornou) {
    if ($retornou) return;
    ok(end($cabecalhos) === ['Location: https://painel.ex.com/servlet/AutoLoginServlet?userLoginId=TOK%2B1&role=customer', 303], 'painel: abre para o titular em serviço sem servidor');
    ok(!str_contains(implode('', $log), 'TOK') && ob_get_length() === 0, 'painel: token fora do log e do HTML');
    ob_end_flush();
    echo "$n verificações passaram\n";
});
ob_start();
seixastecrc_painel($hosp);
$retornou = true;
ok(false, 'painel: a requisição não foi encerrada');
