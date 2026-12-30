<?php
namespace SeixasTec\Rc;

use WHMCS\Database\Capsule;

/** Preços de venda cadastrados na ResellerClub (tabela padrão) para o WHMCS. */
class Precos
{
    /** Variação acima disto nunca é aplicada pelo cron nem vem marcada na tela. */
    public const VARIACAO_MAXIMA = 0.5;

    /** TLDs que a última consulta de ausentes no WHMCS trouxe sem preço para o menor período. */
    public array $semPrecoInicial = [];

    public function __construct(private Api $api)
    {
    }

    /** TLD => chave de produto, a partir de products/category-keys-mapping.json. */
    public static function mapaTlds(mixed $mapa): array
    {
        $r = [];
        foreach (is_array($mapa) ? $mapa : [] as $chave => $valor) {
            if (is_string($chave) && is_array($valor) && $valor && array_is_list($valor) && count(array_filter($valor, 'is_string')) === count($valor)) {
                foreach ($valor as $tld) {
                    $r[strtolower(ltrim($tld, '.'))] ??= $chave;
                }
            } else {
                $r += self::mapaTlds($valor);
            }
        }
        return $r;
    }

    /** Preço vindo da API: null se não for um número positivo de ao menos um centavo. */
    private static function preco(mixed $v): ?float
    {
        return is_numeric($v) && is_finite((float) $v) && round((float) $v, 2) > 0 ? (float) $v : null;
    }

    /** Nó da resposta que deveria ser um mapa. Em texto, [1] seria a segunda letra; em lista, a posição não é o período. */
    private static function mapa(mixed $v): array
    {
        return is_array($v) && !array_is_list($v) ? $v : [];
    }

    /** Um preço que some no arredondamento viraria serviço gratuito. */
    private static function converter(float $valor, object $base, object $m): float
    {
        $r = round($valor / $base->rate * $m->rate, 2);
        return $r > 0 ? $r : throw new \RuntimeException(sprintf('O preço %.2f %s vira zero em %s. Corrija o preço ou a cotação antes de sincronizar.', $valor, $base->code, $m->code));
    }

    /**
     * A tabela traz o preço por ano de cada período ("Enter only Per year selling prices in each field",
     * manage.resellerclub.com/kb/servlet/KBServlet/faq907.html): 2 anos custam 2 x o valor do período 2.
     * Período sem preço fica de fora: não há regra documentada para deduzi-lo.
     */
    public static function calcular(array $p, ?float $promocao = null): ?array
    {
        $total = function (string $acao, int $limite) use ($p): array {
            $r = [];
            $valores = self::mapa($p[$acao] ?? null);
            for ($ano = 1; $ano <= $limite; $ano++) {
                if (($valor = self::preco($valores[$ano] ?? null)) > 0) {
                    $r[$ano] = round($ano * $valor, 2);
                }
            }
            return $r;
        };
        $r = ['register' => $total('addnewdomain', 10), 'renew' => $total('renewdomain', 9), 'transfer' => $total('addtransferdomain', 10), 'redemption' => ($resgate = self::preco(self::mapa($p['restoredomain'] ?? null)[1] ?? null)) > 0 ? round($resgate, 2) : 0.0];
        if ($promocao !== null && isset($r['register'][1])) {
            $r['register'][1] = round($promocao, 2); // só a promoção do período de 1 ano é lida
        }
        return $r['register'] && $r['renew'] ? $r : null;
    }

    public function promocoes(): array
    {
        $agora = time();
        return array_values(array_filter((array) $this->api->get('resellers/promo-details.json'), fn($p) => is_array($p)
            && is_string($p['productkey'] ?? null) && is_string($p['actiontype'] ?? '') && is_scalar($p['period'] ?? '')
            && in_array($p['isactive'] ?? false, [true, 'true', '1', 1], true)
            && (int) ($p['starttime'] ?? 0) <= $agora && (int) ($p['endtime'] ?? 0) >= $agora));
    }

    /** Todos os TLDs vendidos na ResellerClub: tld => preços calculados. */
    public function tlds(): array
    {
        $precos = self::mapa($this->api->get('products/customer-price.json'));
        $promos = [];
        if (Rc::ligado('usar_promo')) {
            foreach ($this->promocoes() as $p) {
                if (stripos($p['actiontype'] ?? '', 'addnew') !== false && (string) ($p['period'] ?? '') === '1' && ($valor = self::preco($p['customerprice'] ?? null)) > 0) {
                    $promos[$p['productkey']] = [$valor, (int) $p['endtime']];
                }
            }
        }
        $r = [];
        foreach (self::mapaTlds($this->api->get('products/category-keys-mapping.json')) as $tld => $chave) {
            if ($calculado = self::calcular(self::mapa($precos[$chave] ?? null), $promos[$chave][0] ?? null)) {
                $r[$tld] = $calculado + (isset($promos[$chave]) ? ['promo_ate' => $promos[$chave][1]] : []);
            }
        }
        ksort($r);
        return $r;
    }

    /** Compara só os períodos já vendidos no WHMCS. */
    public function diferencasTlds(): array
    {
        [$base, $moedas, $cotacoes] = self::moedas();
        $porMoeda = [];
        foreach ($moedas as $m) {
            $porMoeda[$m->id] = Rc::whmcs('GetTLDPricing', ['currencyid' => $m->id])['pricing'];
        }
        $atuais = $porMoeda[$base->id];
        $novos = $this->tlds();
        $r = [];
        foreach (Capsule::table('tbldomainpricing')->where('autoreg', Rc::REGISTRADOR)->pluck('extension') as $ext) {
            $tld = strtolower(ltrim($ext, '.'));
            if (!isset($novos[$tld])) {
                $r[$tld] = ['aviso' => 'sem preço na ResellerClub', 'mudancas' => [], 'novo' => null, 'alerta' => true];
                continue;
            }
            $novo = ['register' => [], 'renew' => [], 'transfer' => []];
            $mudancas = [];
            $semPreco = [];
            $alerta = $convertidos = false;
            foreach (array_keys($novo) as $tipo) {
                foreach ((array) ($atuais[$tld][$tipo] ?? []) as $anos => $atual) {
                    $atual = (float) $atual;
                    $valor = $novos[$tld][$tipo][$anos] ?? $atual;
                    if ($atual >= 0 && !isset($novos[$tld][$tipo][$anos])) {
                        $semPreco["$tipo $anos"] = "$tipo $anos ano(s)";
                    }
                    $novo[$tipo][$anos] = $valor;
                    if (self::difere($atual, $valor)) {
                        $mudancas[] = [$tipo, $anos, $atual, $valor];
                        $alerta = $alerta || self::exagerada($atual, $valor);
                    }
                }
            }
            if (Rc::ligado('resgate') && $novos[$tld]['redemption'] > 0) {
                $atual = (float) (((array) ($atuais[$tld]['redemption_period'] ?? []))['price'] ?? 0);
                $novo['redemption'] = $novos[$tld]['redemption'];
                if (self::difere($atual, $novo['redemption'])) {
                    $mudancas[] = ['redemption', 1, $atual, $novo['redemption']];
                    $alerta = $alerta || self::exagerada($atual, $novo['redemption']);
                }
            }
            // O CreateOrUpdateTLD regrava todas as moedas pela cotação, inclusive preços ajustados à mão.
            foreach ($moedas as $m) {
                if ($m->id == $base->id) {
                    continue;
                }
                $la = $porMoeda[$m->id][$tld] ?? [];
                foreach ($novo as $tipo => $valores) {
                    $atuaisLa = $tipo === 'redemption' ? [1 => ((array) ($la['redemption_period'] ?? []))['price'] ?? 0] : (array) ($la[$tipo] ?? []);
                    foreach ((array) $valores as $anos => $valor) {
                        $anos = $tipo === 'redemption' ? 1 : $anos;
                        $atual = (float) ($atuaisLa[$anos] ?? 0);
                        $valor = $valor > 0 ? self::converter((float) $valor, $base, $m) : 0.0;
                        if (self::difere($atual, $valor)) {
                            $mudancas[] = [$tipo, $anos, $atual, $valor, $m->code];
                            $alerta = $alerta || self::exagerada($atual, $valor);
                            $convertidos = $convertidos || isset($semPreco["$tipo $anos"]);
                        }
                    }
                }
            }
            $falta = $semPreco ? 'períodos sem preço na ResellerClub, ' . ($convertidos ? "mantidos em $base->code e refeitos pela cotação nas outras moedas" : 'mantidos como estão') . ': ' . implode(', ', $semPreco) : '';
            if (!$mudancas && $falta) {
                $r[$tld] = ['aviso' => $falta, 'mudancas' => [], 'novo' => null, 'alerta' => true];
            }
            if ($mudancas) {
                $r[$tld] = ['aviso' => implode('; ', array_filter([$alerta ? 'variação acima de 50%' : '', $falta])), 'mudancas' => $mudancas, 'novo' => $novo + array_intersect_key($novos[$tld], ['promo_ate' => 1]), 'alerta' => $alerta || $convertidos, // sem preço remoto, só o administrador decide refazer as outras moedas
                    'antes' => ['cotacoes' => $cotacoes, 'precos' => array_map(fn($p) => $p[$tld] ?? null, $porMoeda)]];
            }
        }
        return $r;
    }

    /**
     * Moeda de venda, todas as moedas e o resumo de tudo que é igual para todos os preços: taxas e ajustes do addon.
     * Quem calcula lê isto antes de qualquer outra coisa; quem grava confere o resumo.
     */
    private static function moedas(bool $travar = false): array
    {
        if ($travar) {
            Capsule::table('tbladdonmodules')->where('module', 'seixastecrc')->lockForUpdate()->get();
        }
        $moedas = Capsule::table('tblcurrencies')->when($travar, fn($q) => $q->lockForUpdate())->orderBy('id')->get(['id', 'code', 'rate']);
        foreach ($moedas as $m) {
            if (!is_numeric($m->rate) || !is_finite((float) $m->rate) || $m->rate <= 0) {
                throw new \RuntimeException("A moeda {$m->code} está com cotação inválida no WHMCS ({$m->rate}): o preço nela sairia zerado. Corrija em Configurações > Moedas.");
            }
        }
        $codigo = strtoupper(Rc::config('moeda'));
        $base = $moedas->first(fn($m) => strtoupper($m->code) === $codigo)
            ?? throw new \RuntimeException("Moeda \"$codigo\" não existe no WHMCS. Corrija a configuração do addon.");
        return [$base, $moedas, ['base' => $base->code, 'codigos' => $moedas->pluck('code', 'id')->all(), 'ajustes' => array_map([Rc::class, 'config'], ['preco_produto', 'usar_promo', 'resgate'])] + $moedas->pluck('rate', 'id')->all()];
    }

    private static function conferirCotacoes(array $usadas, ?array $atuais = null): void
    {
        if (($atuais ?? self::moedas()[2]) != $usadas) {
            throw new \RuntimeException('A cotação, a moeda de venda ou a configuração de preços mudou no WHMCS depois da comparação. Confira a lista atual.');
        }
    }

    /** Compara em centavos: 10.01 - 10.00 em ponto flutuante dá menos que 0.01. */
    private static function difere(float $a, float $b): bool
    {
        return (int) round($a * 100) !== (int) round($b * 100);
    }

    public static function exagerada(float $atual, float $novo): bool
    {
        [$atual, $novo] = [(int) round($atual * 100), (int) round($novo * 100)]; // em centavos, como em difere()
        return $atual <= 0 || abs($novo - $atual) > $atual * self::VARIACAO_MAXIMA;
    }

    /** TLDs vendidos na ResellerClub e ausentes no WHMCS, com a moeda e as taxas em que o preço foi apresentado. */
    public function tldsForaDoWhmcs(): array
    {
        [, , $cotacoes] = self::moedas();
        $locais = Capsule::table('tbldomainpricing')->pluck('extension')->map(fn($e) => strtolower(ltrim($e, '.')))->all();
        $fora = array_diff_key($this->tlds(), array_flip($locais));
        $vendaveis = array_filter($fora, fn($x, $tld) => isset($x['register'][Rc::anosPadrao($tld)], $x['renew'][Rc::anosPadrao($tld)]), ARRAY_FILTER_USE_BOTH);
        $this->semPrecoInicial = array_keys(array_diff_key($fora, $vendaveis));
        return array_map(fn($x) => $x + ['cotacoes' => $cotacoes], $vendaveis);
    }

    /** O CreateOrUpdateTLD converte o valor para as demais moedas ativas do WHMCS. */
    public function gravarTld(string $tld, array $novo, array $antes, bool $criar = false): void
    {
        if (!$criar && !Capsule::table('tbldomainpricing')->where('extension', ".$tld")->where('autoreg', Rc::REGISTRADOR)->exists()) {
            throw new \RuntimeException('O TLD não usa mais o registrador ResellerClub.');
        }
        foreach ($antes['precos'] ?? [] as $moeda => $precos) {
            if ((Rc::whmcs('GetTLDPricing', ['currencyid' => $moeda])['pricing'][$tld] ?? null) != $precos) {
                throw new \RuntimeException('O preço mudou no WHMCS depois da comparação. Confira a lista atual.');
            }
        }
        [$base, $moedas, $cotacoes] = self::moedas();
        self::conferirCotacoes($antes['cotacoes'], $cotacoes);
        $dados = ['extension' => ".$tld", 'currency_code' => $antes['cotacoes']['base']]
            + array_filter(array_intersect_key($novo, array_flip(['register', 'renew', 'transfer'])));
        if ($criar) {
            // Limite de anos e proteção de identidade variam por TLD e a API não informa: nasce só o menor período, sem a proteção.
            $anos = Rc::anosPadrao($tld);
            foreach (['register', 'renew', 'transfer'] as $tipo) {
                $dados[$tipo] = array_intersect_key($novo[$tipo], [$anos => 1]);
            }
            // O WHMCS só aceita transferência no menor período de registro.
            $dados = array_filter($dados);
            $dados += ['auto_registrar' => Rc::REGISTRADOR, 'epp_required' => true, 'dns_management' => true, 'id_protection' => false];
        }
        if (Rc::ligado('resgate') && ($novo['redemption'] ?? 0) > 0) {
            $dados['redemption_period_fee'] = $novo['redemption'];
        }
        if (isset($dados['register'][1], $novo['promo_ate']) && $novo['promo_ate'] < time()) {
            throw new \RuntimeException('A promoção terminou depois do cálculo. Confira a lista atual.');
        }
        // O próprio WHMCS converte para as outras moedas: um preço que vire zero nelas é recusado aqui.
        foreach (['register', 'renew', 'transfer', 'redemption_period_fee'] as $tipo) {
            foreach (array_filter((array) ($dados[$tipo] ?? []), fn($v) => $v > 0) as $valor) {
                foreach ($moedas as $m) {
                    self::converter((float) $valor, $base, $m);
                }
            }
        }
        Rc::whmcs('CreateOrUpdateTLD', $dados);
    }

    // ---- Produtos ----

    private static function modo(): string
    {
        $modo = Rc::config('preco_produto');
        return in_array($modo, ['mensal', 'total'], true) ? $modo
            : throw new \RuntimeException('Defina "Preço de produto na API" na configuração do addon antes de sincronizar produtos.');
    }

    private static function no(array $tabela, string $familia): array
    {
        return self::mapa($tabela[Rc::FAMILIAS[$familia][1]] ?? (str_starts_with($familia, 'cloudsites/') ? $tabela['cloudsites'] ?? null : null));
    }

    /** Valor por período para um plano (ou por conta, nos e-mails): meses => total do período. */
    public static function periodos(array $tabela, string $familia, string $plano, string $modo): array
    {
        $no = self::no($tabela, $familia);
        // E-mail tem preço por faixa de contas. Usa a faixa mais cara para nunca vender abaixo do cadastrado.
        $fontes = Rc::ehEmail($familia) ? array_values(self::mapa($no['email_account_ranges'] ?? null)) : [self::mapa($no['plans'] ?? null)[$plano] ?? $no[$plano] ?? null];
        $r = [];
        foreach ($fontes ? array_keys(Rc::COLUNAS) : [] as $meses) {
            $valores = [];
            foreach ($fontes as $fonte) {
                foreach (['add', 'renew'] as $acao) {
                    $valores[] = self::preco(self::mapa(self::mapa($fonte)[$acao] ?? null)[$meses] ?? null);
                }
            }
            // O WHMCS cobra o mesmo valor na contratação e na renovação: vale o maior, e só se todos forem conhecidos.
            if (!in_array(null, $valores, true)) {
                $r[$meses] = round(max($valores) * ($modo === 'mensal' ? $meses : 1), 2);
            }
        }
        return $r;
    }

    /** Planos vendáveis na ResellerClub: "familia|plano" => dados. */
    public function planos(): array
    {
        [, , $cotacoes] = self::moedas();
        $tabela = self::mapa($this->api->get('products/customer-price.json'));
        $modo = self::modo();
        $detalhes = $this->api->get('products/plan-details.json');
        $existentes = self::existentes();
        $r = [];
        foreach (Rc::FAMILIAS as $familia => [$rotulo, $chave]) {
            $no = self::no($tabela, $familia);
            $ids = Rc::ehEmail($familia) ? [''] : array_filter(array_keys(self::mapa($no['plans'] ?? $no)), 'is_numeric');
            foreach ($ids as $id) {
                $precos = self::periodos($tabela, $familia, (string) $id, $modo);
                if ($precos) {
                    $d = $detalhes[$chave][$id] ?? [];
                    $nome = is_array($d) ? ($d['name'] ?? $d['plan_name'] ?? $d['planname'] ?? '') : '';
                    $r["$familia|$id"] = ['familia' => $familia, 'plano' => (string) $id, 'precos' => $precos, 'cotacoes' => $cotacoes, 'produto' => $existentes["$familia|$id"] ?? null,
                        'nome' => $rotulo . ($id === '' ? '' : ' - ' . (is_string($nome) && $nome !== '' ? $nome : "plano $id"))];
                }
            }
        }
        return $r;
    }

    /**
     * Produtos do módulo: "familia|plano" => 0 se completo, ou o ID do produto de e-mail ainda oculto
     * que ficou sem a opção de contas porque a criação parou no meio.
     */
    public static function existentes(): array
    {
        $r = [];
        foreach (Capsule::table('tblproducts')->where('servertype', 'seixastecrc')->get() as $p) {
            $incompleto = Rc::ehEmail((string) $p->configoption1) && $p->hidden && !Capsule::table('tblproductconfiglinks as l')->join('tblproductconfigoptions as o', 'o.gid', '=', 'l.gid')
                ->where('l.pid', $p->id)->where('o.optionname', 'like', 'contas|%')->exists();
            $chave = "$p->configoption1|" . (Rc::ehEmail((string) $p->configoption1) ? '' : $p->configoption2);
            $r[$chave] = ($r[$chave] ?? 1) === 0 || !$incompleto ? 0 : (int) $p->id;
        }
        return $r;
    }

    /** Cria o produto oculto; nos e-mails, também a opção configurável de contas adicionais. Repetir completa o que faltou. */
    public function criarProduto(array $plano, int $grupo): int
    {
        $pid = self::existentes()["{$plano['familia']}|{$plano['plano']}"] ?? null;
        if ($pid === 0) {
            throw new \RuntimeException('Já existe um produto deste plano no WHMCS.');
        }
        if ($pid !== $plano['produto']) {
            throw new \RuntimeException('O produto a completar mudou no WHMCS. Confira a lista atual.');
        }
        [$base, $moedas, $cotacoes] = self::moedas();
        self::conferirCotacoes($plano['cotacoes'], $cotacoes);
        $precos = self::porMoeda($plano['precos'], $base, $moedas);
        $email = Rc::ehEmail($plano['familia']);
        $pid ??= (int) Rc::whmcs('AddProduct', [
            'name' => $plano['nome'],
            'gid' => $grupo,
            'type' => Rc::FAMILIAS[$plano['familia']][2],
            'paytype' => 'recurring',
            'hidden' => true,
            'showdomainoptions' => true,
            'autosetup' => 'payment',
            'welcomeemail' => self::modeloBoasVindas(),
            'module' => 'seixastecrc',
            'configoption1' => $plano['familia'],
            'configoption2' => $plano['plano'],
            'configoption3' => $email ? 1 : '',
            'pricing' => $precos,
        ])['pid'];
        if ($email) {
            Capsule::connection()->transaction(function () use ($pid, $plano, $precos, $base, $moedas) {
                // Ao completar, o produto pode ter preço antigo: conta incluída e conta adicional ficariam com valores diferentes.
                $contas = max(1, (int) Capsule::table('tblproducts')->where('id', $pid)->value('configoption3'));
                $esperado = self::porMoeda(array_map(fn($v) => $v * $contas, $plano['precos']), $base, $moedas);
                foreach ($plano['produto'] ? Capsule::table('tblpricing')->where('type', 'product')->where('relid', $pid)->get() : [] as $atual) {
                    foreach ($esperado[$atual->currency] ?? [] as $coluna => $valor) {
                        if ($atual->$coluna >= 0 && $valor < 0) {
                            throw new \RuntimeException("O produto #$pid vende um ciclo que a ResellerClub não oferece mais (coluna $coluna). Desative esse ciclo no produto e repita.");
                        }
                        if ($atual->$coluna >= 0 && self::difere((float) $atual->$coluna, $valor)) {
                            throw new \RuntimeException("O preço do produto #$pid não é mais o da ResellerClub. Atualize-o em Preços diferentes e repita.");
                        }
                    }
                }
                $g = Capsule::table('tblproductconfiggroups')->insertGetId(['name' => $plano['nome'] . ": contas (#$pid)", 'description' => '']);
                Capsule::table('tblproductconfiglinks')->insert(['gid' => $g, 'pid' => $pid]);
                $o = Capsule::table('tblproductconfigoptions')->insertGetId(['gid' => $g, 'optionname' => 'contas|Contas adicionais', 'optiontype' => 4, 'qtyminimum' => 0, 'qtymaximum' => 0, 'order' => 0, 'hidden' => 0]);
                $s = Capsule::table('tblproductconfigoptionssub')->insertGetId(['configid' => $o, 'optionname' => 'conta(s)', 'sortorder' => 0, 'hidden' => 0]);
                foreach ($precos as $moeda => $valores) {
                    Capsule::table('tblpricing')->insert(['type' => 'configoptions', 'currency' => $moeda, 'relid' => $s,
                        'msetupfee' => 0, 'qsetupfee' => 0, 'ssetupfee' => 0, 'asetupfee' => 0, 'bsetupfee' => 0, 'tsetupfee' => 0] + $valores);
                }
            });
        }
        return $pid;
    }

    /** moeda => coluna => valor; -1 desativa o ciclo. */
    private static function porMoeda(array $precos, object $base, iterable $moedas): array
    {
        $r = [];
        foreach ($moedas as $m) {
            foreach (Rc::COLUNAS as $meses => $coluna) {
                $r[$m->id][$coluna] = isset($precos[$meses]) ? self::converter($precos[$meses], $base, $m) : -1;
            }
        }
        return $r;
    }

    public function diferencasProdutos(): array
    {
        [$base, $moedas, $cotacoes] = self::moedas();
        $tabela = self::mapa($this->api->get('products/customer-price.json')); // antes do modo: é este valor, no Module Log, que o administrador compara para escolher
        $modo = self::modo();
        $r = [];
        foreach (Capsule::table('tblproducts')->where('servertype', 'seixastecrc')->get() as $p) {
            if (!isset(Rc::FAMILIAS[$p->configoption1])) {
                continue;
            }
            $config = self::configuracao($p); // antes dos alvos: o que mudar durante o cálculo é percebido na gravação
            $unidade = self::periodos($tabela, $p->configoption1, (string) $p->configoption2, $modo);
            $mudancas = [];
            $linhas = [];
            $donas = [];
            $alerta = false;
            $contas = Rc::ehEmail($p->configoption1) ? max(1, (int) $p->configoption3) : 1;
            $alvos = [['product', $p->id, $contas]];
            $compartilhada = false;
            $subs = !Rc::ehEmail($p->configoption1) ? [] : Capsule::table('tblproductconfiglinks as l')->join('tblproductconfigoptions as o', 'o.gid', '=', 'l.gid')
                ->join('tblproductconfigoptionssub as s', 's.configid', '=', 'o.id')
                ->where('l.pid', $p->id)->where('o.optionname', 'like', 'contas|%')->get(['s.id', 'l.gid']);
            foreach ($subs as $sub) {
                // Num grupo usado por vários produtos, o último sincronizado definiria o preço de todos.
                if (Capsule::table('tblproductconfiglinks')->where('gid', $sub->gid)->where('pid', '!=', $p->id)->exists()) {
                    $compartilhada = true;
                    continue;
                }
                $alvos[] = ['configoptions', $sub->id, 1];
            }
            foreach ($alvos as [$tipo, $relid, $vezes]) {
                $porMoeda = self::porMoeda(array_map(fn($v) => $v * $vezes, $unidade), $base, $moedas);
                foreach (Capsule::table('tblpricing')->where('type', $tipo)->where('relid', $relid)->get() as $linha) {
                    foreach (Rc::COLUNAS as $coluna) {
                        $atual = (float) $linha->$coluna;
                        $novo = $porMoeda[$linha->currency][$coluna] ?? -1;
                        // Ciclo desativado no WHMCS ou sem preço na ResellerClub fica como está.
                        if ($atual < 0 || $novo < 0 || !self::difere($atual, $novo)) {
                            continue;
                        }
                        $mudancas[] = [$tipo === 'product' ? 'produto' : 'conta adicional', $coluna . ' (moeda ' . $linha->currency . ')', $atual, $novo];
                        $linhas[$linha->id][$coluna] = [$atual, $novo];
                        $donas[$linha->id] = self::dona($linha);
                        $alerta = $alerta || self::exagerada($atual, $novo);
                    }
                }
            }
            if ($mudancas || $compartilhada) {
                $r[$p->id] = ['nome' => $p->name, 'mudancas' => $mudancas, 'linhas' => $linhas, 'donas' => $donas, 'cotacoes' => $cotacoes, 'config' => $config, 'alerta' => $alerta || $compartilhada,
                    'aviso' => implode('; ', array_filter([$alerta ? 'variação acima de 50%' : '', $compartilhada ? 'opção de contas compartilhada com outro produto: ajuste o preço dela à mão' : '']))];
            }
        }
        return $r;
    }

    /** De que item e moeda é uma linha de preço. */
    private static function dona(object $linha): string
    {
        return "$linha->type:$linha->relid:$linha->currency";
    }

    /** O que define o preço de um produto: se mudar, o cálculo anterior não vale. */
    private static function configuracao(object $p, bool $travar = false): array
    {
        // Numa transação, a leitura comum pode mostrar o estado de quando ela começou; com trava, mostra o atual.
        $q = fn($q) => $travar ? $q->lockForUpdate() : $q;
        // Quem mais usa os grupos de opções do produto: num grupo compartilhado, o preço da opção não é só dele.
        $grupos = $q(Capsule::table('tblproductconfiglinks'))->whereIn('gid', $q(Capsule::table('tblproductconfiglinks'))->where('pid', $p->id)->pluck('gid')->all())->orderBy('gid')->orderBy('pid')->get(['gid', 'pid'])
            ->map(fn($l) => "$l->gid:$l->pid")->implode(',');
        $opcoes = $q(Capsule::table('tblproductconfiglinks as l'))->join('tblproductconfigoptions as o', 'o.gid', '=', 'l.gid')->join('tblproductconfigoptionssub as s', 's.configid', '=', 'o.id')
            ->where('l.pid', $p->id)->orderBy('s.id')->get(['o.id as opcao', 'o.optionname', 'o.optiontype', 's.id'])->toJson();
        return array_map('strval', [$p->id, $p->servertype, $p->configoption1, $p->configoption2, $p->configoption3, $grupos, $opcoes]);
    }

    public function gravarProduto(array $diferenca): void
    {
        Capsule::connection()->transaction(function () use ($diferenca) {
            $p = Capsule::table('tblproducts')->where('id', (int) $diferenca['config'][0])->lockForUpdate()->first();
            if (!$p || self::configuracao($p, true) !== $diferenca['config']) {
                throw new \RuntimeException('A configuração do produto mudou depois da comparação. Confira a lista atual.');
            }
            foreach ($diferenca['linhas'] as $id => $valores) {
                $q = Capsule::table('tblpricing')->where('id', $id);
                $linha = $q->lockForUpdate()->first();
                foreach ($valores as $coluna => [$antes]) {
                    if (!$linha || self::dona($linha) !== $diferenca['donas'][$id] || self::difere((float) $linha->$coluna, $antes)) {
                        throw new \RuntimeException('O preço mudou no WHMCS depois da comparação. Confira a lista atual.');
                    }
                }
            }
            // Depois de toda espera por trava: a cotação fica presa até o fim, e a primeira leitura comum fixa o que a transação enxerga.
            self::conferirCotacoes($diferenca['cotacoes'], self::moedas(true)[2]);
            foreach ($diferenca['linhas'] as $id => $valores) {
                Capsule::table('tblpricing')->where('id', $id)->update(array_column(array_map(fn($c, $v) => [$c, $v[1]], array_keys($valores), $valores), 1, 0));
            }
        });
    }

    public function recalcularRecorrentes(): string
    {
        return Rc::recalcular(fn() => Capsule::table('tblhosting')->join('tblproducts', 'tblproducts.id', '=', 'tblhosting.packageid')
            ->where('tblproducts.servertype', 'seixastecrc')->where('tblhosting.domainstatus', 'Active'), 'tblhosting.id',
            fn($id) => Rc::whmcs('UpdateClientProduct', ['serviceid' => $id, 'autorecalc' => true]));
    }

    public static function modeloBoasVindas(): int
    {
        $nome = 'SeixasTec ResellerClub - Boas-vindas';
        $id = Capsule::table('tblemailtemplates')->where('type', 'product')->where('name', $nome)->value('id');
        return (int) ($id ?: Capsule::table('tblemailtemplates')->insertGetId([
            'type' => 'product',
            'name' => $nome,
            'subject' => 'Seu serviço {$service_product_name} está ativo',
            'message' => '<p>Olá, {$client_name}.</p><p>O serviço <strong>{$service_product_name}</strong> para o domínio <strong>{$service_domain}</strong> foi ativado.</p>'
                . '<p>Os registros DNS necessários e o gerenciamento do serviço estão na página do serviço, na área do cliente: {$whmcs_link}</p><p>{$signature}</p>',
            'attachments' => '', 'fromname' => '', 'fromemail' => '', 'disabled' => 0, 'custom' => 1, 'language' => '', 'copyto' => '', 'blind_copy_to' => '', 'plaintext' => 0,
        ]));
    }
}
