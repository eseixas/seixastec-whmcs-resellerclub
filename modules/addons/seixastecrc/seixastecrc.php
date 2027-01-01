<?php
if (!defined('WHMCS')) {
    die('Acesso direto negado.');
}

require_once __DIR__ . '/lib/bootstrap.php';

use SeixasTec\Rc\{Api, Clientes, Dominios, Importacoes, Pedidos, Precos, Rc, Rotinas};
use WHMCS\Database\Capsule;

function seixastecrc_config()
{
    $sim = fn(string $nome, string $descricao) => ['FriendlyName' => $nome, 'Type' => 'yesno', 'Description' => $descricao];
    return [
        'name' => 'SeixasTec ResellerClub',
        'description' => 'Clientes, domínios, preços, e-mail, cloud e revenda da ResellerClub. Usa as credenciais do registrador ResellerClub do WHMCS.',
        'version' => '1.3.1',
        'author' => 'SeixasTec',
        'language' => 'portuguese-br',
        'fields' => [
            'moeda' => ['FriendlyName' => 'Moeda de venda na ResellerClub', 'Type' => 'text', 'Size' => 5, 'Default' => 'BRL', 'Description' => 'Código de uma moeda cadastrada no WHMCS'],
            'preco_produto' => ['FriendlyName' => 'Preço de produto na API', 'Type' => 'dropdown', 'Default' => 'indefinido',
                'Options' => ['indefinido' => 'Ainda não conferido (bloqueia preços de produto)', 'mensal' => 'Valor por mês', 'total' => 'Valor total do período'],
                'Description' => 'Compare um plano de 12 meses com o painel antes de escolher'],
            'painel' => ['FriendlyName' => 'Painel do cliente', 'Type' => 'text', 'Size' => 50, 'Default' => 'https://manage.resellerclub.com', 'Description' => 'Endereço usado no acesso único'],
            'saldo' => $sim('Consultar saldo', 'A documentação da API só descreve esta consulta para sub-revendas. Ligue, compare com o painel e deixe ligado apenas se o valor for o mesmo'),
            'saldo_minimo' => ['FriendlyName' => 'Saldo mínimo', 'Type' => 'text', 'Size' => 10, 'Description' => 'Avisa os administradores abaixo deste valor. Depende de Consultar saldo. Vazio desliga.'],
            'sinc_clientes' => $sim('Sincronizar clientes', 'Cria e atualiza na ResellerClub os clientes criados e editados no WHMCS. A senha não é enviada: a conta recebe uma aleatória e o cliente gerencia tudo pela página do serviço'),
            'excluir_clientes' => $sim('Excluir clientes', 'Exclui na ResellerClub, no cron diário, o cliente excluído no WHMCS. Não tem volta'),
            'cloud_manual' => $sim('Cloud Hosting sem renovação automática', 'Confirmo que a renovação automática está desligada na ResellerClub, na conta e nos pedidos de Cloud Hosting. A API não permite desligá-la. Sem isto, o addon não contrata nem renova Cloud Hosting'),
            'usar_promo' => $sim('Aplicar promoções de TLD', 'Usa o preço promocional no primeiro ano de registro'),
            'resgate' => $sim('Sincronizar taxa de resgate', 'Inclui a taxa de redenção na sincronização de TLDs'),
            'cron_precos' => $sim('Cron: preços de TLD', 'Variações acima de 50% ficam retidas para revisão'),
            'cron_produtos' => $sim('Cron: preços de produto', 'Variações acima de 50% ficam retidas para revisão'),
            'cron_transferencia' => $sim('Cron: transferências', 'Ativa no WHMCS as transferências concluídas'),
            'cron_raa' => $sim('Cron: verificação de titular', 'Lista por e-mail os domínios com verificação pendente'),
        ],
    ];
}

function seixastecrc_activate()
{
    try {
        $criar = fn(string $tabela, callable $colunas) => Capsule::schema()->hasTable($tabela) || Capsule::schema()->create($tabela, $colunas);
        $criar(Pedidos::TABELA, function ($t) {
            $t->unsignedInteger('servico')->primary();
            $t->unsignedInteger('cliente');
            $t->unsignedBigInteger('pedido')->nullable()->unique();
            $t->string('familia', 40);
            $t->string('plano', 20)->default('');
            $t->string('conta', 40);
            $t->unsignedBigInteger('customer');
            $t->unsignedInteger('contas')->nullable();
            $t->string('adicionais', 50)->default('');
            $t->text('operacao')->nullable();
        });
        $criar(Pedidos::FATURAS, function ($t) {
            $t->unsignedInteger('item')->primary(); // tblinvoiceitems.id
            $t->unsignedInteger('servico')->index();
            $t->unsignedInteger('meses')->nullable();
            $t->boolean('usada')->default(false);
        });
        $criar(Clientes::TABELA, function ($t) {
            $t->unsignedInteger('cliente')->primary();
            $t->unsignedBigInteger('customer')->unique();
            $t->boolean('excluir')->nullable();
            $t->string('conta', 40);
        });
        $criar(Importacoes::TABELA, function ($t) {
            $t->string('chave', 190)->primary();
            $t->string('tentativa', 12);
            $t->text('estado')->nullable();
            $t->text('dados');
            $t->unsignedInteger('ordem')->nullable();
            $t->unsignedInteger('alvo')->nullable();
        });
        $criar(Dominios::MOVIMENTOS, function ($t) {
            $t->string('dominio', 190)->primary();
            $t->string('tentativa', 12);
            $t->unsignedBigInteger('pedido');
            $t->unsignedBigInteger('origem');
            $t->unsignedBigInteger('destino');
        });
        return ['status' => 'success', 'description' => 'Ativado. Todas as automações começam desligadas.'];
    } catch (\Throwable $e) {
        return ['status' => 'error', 'description' => 'Falha ao criar as tabelas: ' . $e->getMessage()];
    }
}

function seixastecrc_deactivate()
{
    // Sem os vínculos, renovar e suspender deixam de funcionar: as tabelas só saem por decisão manual.
    return ['status' => 'success', 'description' => 'Desativado. As tabelas mod_seixastecrc_* foram mantidas.'];
}

function seixastecrc_output($vars)
{
    $link = $vars['modulelink'];
    $abas = ['inicio' => 'Início', 'clientes' => 'Clientes', 'dominios' => 'Domínios', 'tlds' => 'Preços de TLD', 'produtos' => 'Produtos', 'servicos' => 'Serviços'];
    $aba = isset($abas[$_GET['aba'] ?? '']) ? $_GET['aba'] : 'inicio';

    echo '<div class="rca-wrap">';
    echo seixastecrc_estilo();
    echo '<nav class="rca-tabs-nav" aria-label="Seções do addon"><ul class="rca-tabs">';
    foreach ($abas as $id => $nome) {
        $ativa = $id === $aba;
        echo '<li><a href="' . seixastecrc_e("$link&aba=$id") . '"' . ($ativa ? ' class="rca-active" aria-current="page"' : '') . '>' . $nome . '</a></li>';
    }
    echo '</ul></nav><div class="rca-body">';
    try {
        $api = Api::doWhmcs();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            check_token('WHMCS.admin.default');
            // Uma ação administrativa por vez: as listas são refeitas e conferidas já com a trava.
            Rc::exclusivo('admin', fn() => seixastecrc_executar($api, (string) ($_POST['acao'] ?? ''), $_POST));
        }
        ('seixastecrc_aba_' . $aba)($api);
    } catch (\Throwable $e) {
        echo seixastecrc_aviso('danger', $e->getMessage());
    }
    echo '</div></div>';
}

/** Executa por item e informa cada resultado. As listas são refeitas aqui: o formulário só envia a seleção. */
function seixastecrc_executar(Api $api, string $acao, array $post): void
{
    $itens = array_map('strval', array_filter((array) ($post['itens'] ?? []), 'is_scalar'));
    $campo = fn(string $nome, string $id) => is_scalar($post[$nome][$id] ?? null) ? trim((string) $post[$nome][$id]) : '';
    $pagamento = is_scalar($post['pagamento'] ?? null) ? (string) $post['pagamento'] : '';
    $clientes = new Clientes($api);
    $dominios = new Dominios($api);
    $precos = new Precos($api);
    $pedidos = new Pedidos($api);
    $de = function (array $lista, string $marcado) {
        $id = seixastecrc_sem_marca($marcado);
        $linha = $lista[$id] ?? throw new \RuntimeException("$id não está mais na lista.");
        return seixastecrc_marca($id, $linha) === $marcado ? $linha : throw new \RuntimeException('os dados mudaram desde que a tela foi aberta. Confira a lista atual.');
    };
    $exige = function () use ($post) {
        if (empty($post['confirmo'])) {
            throw new \RuntimeException('Marque a confirmação antes de continuar.');
        }
    };

    $f = match ($acao) {
        'cliente_importar' => (function () use ($clientes, $de) {
            $lista = $clientes->comparar()['importar'];
            return fn($id) => "cliente #{$clientes->importar($de($lista, $id))} criado no WHMCS";
        })(),
        'cliente_exportar' => (function () use ($clientes, $de) {
            $lista = $clientes->comparar()['exportar'];
            return function ($id) use ($clientes, $de, $lista) {
                $x = $de($lista, $id);
                return "conta {$clientes->garantir((int) $x['id'], $x)} na ResellerClub";
            };
        })(),
        'cliente_vincular' => (function () use ($clientes, $de) {
            $lista = $clientes->comparar()['confirmar'];
            return function ($id) use ($clientes, $de, $lista) {
                return "vinculado à conta {$clientes->vincular($de($lista, $id))}";
            };
        })(),
        'cliente_excluir' => function ($id) use ($clientes, $de, $exige) {
            $exige();
            $clientes->excluir((int) $de(Clientes::orfaos(), $id)['cliente']);
            return 'conta excluída na ResellerClub';
        },
        'cliente_esquecer' => function ($id) use ($de, $exige) {
            $exige();
            Clientes::esquecer((int) $de(Clientes::orfaos(), $id)['cliente']);
            return 'vínculo local removido';
        },
        'dominio_importar' => (function () use ($dominios, $de, $pagamento) {
            $lista = $dominios->faltantes();
            return fn($id) => "domínio #{$dominios->importar($de($lista, $id), $pagamento)} criado no WHMCS";
        })(),
        'dominio_mover' => (function () use ($dominios, $de, $post) {
            $lista = $dominios->donosDivergentes();
            return function ($id) use ($dominios, $de, $lista, $post) {
                $dominios->mover($de($lista, $id), !empty($post['confirmo']));
                return 'movimentação solicitada. O domínio sai desta lista quando a ResellerClub concluir';
            };
        })(),
        'movimento_liberar' => function ($id) use ($exige, $de) {
            $exige();
            Dominios::liberarMovimento($de(Dominios::movimentos(), $id));
            return 'movimentação encerrada';
        },
        'raa' => (function () use ($dominios, $de) {
            $lista = array_column($dominios->raa(), null, 'pedido');
            return function ($id) use ($dominios, $de, $lista) {
                $dominios->reenviarRaa($de($lista, $id)['pedido']);
                return 'verificação reenviada';
            };
        })(),
        'rfa' => (function () use ($dominios, $de) {
            $lista = array_column(array_filter(iterator_to_array($dominios->transferencias()), fn($x) => $x['autorizavel']), null, 'pedido');
            return function ($id) use ($dominios, $de, $lista) {
                $dominios->reenviarAutorizacao($de($lista, $id));
                return 'autorização reenviada';
            };
        })(),
        'tld_atualizar' => (function () use ($precos, $de) {
            $lista = $precos->diferencasTlds();
            return function ($id) use ($precos, $de, $lista) {
                $x = $de($lista, $id);
                $precos->gravarTld(seixastecrc_sem_marca($id), $x['novo'] ?? throw new \RuntimeException('Sem preço na ResellerClub.'), antes: $x['antes']);
                return 'preço atualizado';
            };
        })(),
        'tld_criar' => (function () use ($precos, $de) {
            $lista = $precos->tldsForaDoWhmcs();
            return function ($id) use ($precos, $de, $lista) {
                $tld = seixastecrc_sem_marca($id);
                if (Capsule::table('tbldomainpricing')->where('extension', ".$tld")->exists()) {
                    throw new \RuntimeException('Já existe no WHMCS.');
                }
                $x = $de($lista, $id);
                $precos->gravarTld($tld, $x, ['cotacoes' => $x['cotacoes']], true);
                return 'TLD criado';
            };
        })(),
        'produto_criar' => (function () use ($precos, $de, $post) {
            $grupo = (int) ($post['grupo'] ?? 0);
            if (!Capsule::table('tblproductgroups')->where('id', $grupo)->exists()) {
                throw new \RuntimeException('Escolha um grupo de produtos.');
            }
            $lista = $precos->planos();
            return fn($id) => "produto oculto #{$precos->criarProduto($de($lista, $id), $grupo)} pronto";
        })(),
        'produto_atualizar' => (function () use ($precos, $de) {
            $lista = $precos->diferencasProdutos();
            return function ($id) use ($precos, $de, $lista) {
                $precos->gravarProduto($de($lista, $id));
                return 'preço atualizado';
            };
        })(),
        'servico_vincular' => (function () use ($pedidos, $de, $campo, $pagamento) {
            $lista = $pedidos->semVinculo()['pedidos'];
            return function ($marcado) use ($pedidos, $de, $campo, $pagamento, $lista) {
                $id = seixastecrc_sem_marca($marcado);
                return 'vinculado ao serviço #' . $pedidos->vincular($de($lista, $marcado), $campo('destino', $id), (int) $campo('contas', $id) ?: null, $pagamento, $campo('ciclo', $id), $campo('adicionais', $id), ctype_digit($campo('renovar', $id)) ? (int) $campo('renovar', $id) : null, $campo('plano', $id));
            };
        })(),
        'operacao_confirmar', 'operacao_liberar' => function ($id) use ($pedidos, $acao, $exige) {
            $exige();
            $pedidos->resolver($id, $acao === 'operacao_confirmar');
            return 'operação resolvida';
        },
        'importacao_retomar' => function ($id) use ($api, $de, $campo) {
            $n = $campo('renovar', seixastecrc_sem_marca($id));
            $i = $de(Importacoes::abertas(), $id);
            return 'concluída no item #' . Importacoes::retomar($api, $i['chave'], ctype_digit($n) ? (int) $n : null, $i['faturas']);
        },
        'importacao_descartar' => function ($id) use ($exige, $de) {
            $exige();
            Importacoes::descartarRemovida($de(Importacoes::abertas(), $id)['chave']);
            return 'registro da importação descartado';
        },
        'dono_reconciliar' => function ($id) use ($pedidos, $de) {
            $pedidos->reconciliarDono($de(Pedidos::vinculos(), $id));
            return 'dono reconciliado';
        },
        'servico_desvincular' => function ($id) use ($exige, $de) {
            $exige();
            Pedidos::desvincular($de(Pedidos::vinculos(), $id));
            return 'vínculo local removido';
        },
        'transferencias' => function () use ($dominios) {
            return 'ativadas: ' . (implode(', ', $dominios->concluirTransferencias()) ?: 'nenhuma');
        },
        'recorrente_dominio' => function () use ($dominios, $exige) {
            $exige();
            return 'domínios: ' . $dominios->recalcularRecorrentes();
        },
        'recorrente_produto' => function () use ($precos, $exige) {
            $exige();
            return 'serviços: ' . $precos->recalcularRecorrentes();
        },
        default => throw new \RuntimeException('Ação desconhecida.'),
    };
    if (in_array($acao, ['transferencias', 'recorrente_dominio', 'recorrente_produto'], true)) {
        $itens = [$acao];
    }
    if (!$itens) {
        echo seixastecrc_aviso('warning', 'Nenhum item selecionado.');
    }
    foreach ($itens as $id) {
        try {
            $texto = seixastecrc_sem_marca($id) . ': ' . $f($id);
            echo seixastecrc_aviso('success', $texto);
            logActivity("SeixasTec ResellerClub: $acao $texto");
        } catch (\Throwable $e) {
            echo seixastecrc_aviso('danger', seixastecrc_sem_marca($id) . ': ' . $e->getMessage());
        }
    }
}

/** Identificador que inclui um resumo da linha exibida: o que é executado é o que foi conferido na tela. */
function seixastecrc_marca(string $id, array $linha): string
{
    return "$id@" . substr(hash('sha256', json_encode($linha, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)), 0, 16);
}

function seixastecrc_sem_marca(string $marcado): string
{
    return preg_replace('/@[0-9a-f]{16}$/', '', $marcado);
}

// ---- Apresentação ----

function seixastecrc_e($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function seixastecrc_estilo(): string
{
    return <<<'CSS'
<style>
.rca-wrap {
    --rc-primary: #2b6cb0;
    --rc-primary-hover: #235893;
    --rc-primary-soft: #ebf4ff;
    --rc-primary-border: #bee3f8;
    --rc-success: #2f855a;
    --rc-success-bg: #f0fff4;
    --rc-success-border: #c6f6d5;
    --rc-warn: #9c4221;
    --rc-warn-bar: #c05621;
    --rc-warn-bg: #fffaf0;
    --rc-warn-border: #fbd38d;
    --rc-danger: #c53030;
    --rc-danger-hover: #9b2c2c;
    --rc-danger-text: #9b2c2c;
    --rc-danger-bg: #fff5f5;
    --rc-danger-border: #fed7d7;
    --rc-info: #2b6cb0;
    --rc-info-bg: #ebf8ff;
    --rc-info-border: #bee3f8;
    --rc-text: #1a202c;
    --rc-text-muted: #4a5568;
    --rc-text-subtle: #4a5568;
    --rc-bg: #ffffff;
    --rc-surface: #f7fafc;
    --rc-surface-hover: #f1f5f9;
    --rc-border: #e2e8f0;
    --rc-border-strong: #64748b;
    --rc-border-hover: #475569;
    --rc-radius: 10px;
    --rc-radius-sm: 6px;
    --rc-shadow-sm: 0 1px 2px rgba(15, 23, 42, 0.05);
    --rc-check-svg: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='none' stroke='%23ffffff' stroke-width='2.4' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M3.5 8.5 6.5 11.5 12.5 4.5'/%3E%3C/svg%3E");
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
    font-size: 13.5px;
    line-height: 1.45;
    color: var(--rc-text);
    text-align: left;
    max-width: 100%;
    box-sizing: border-box;
}
.rca-wrap *, .rca-wrap *::before, .rca-wrap *::after { box-sizing: border-box; }
.rca-wrap :focus-visible { outline: 2px solid var(--rc-primary); outline-offset: 2px; }
.rca-wrap .rca-tabs-nav { margin: 0 0 16px; border-bottom: 1px solid var(--rc-border); }
.rca-wrap .rca-tabs {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-wrap: wrap;
    gap: 2px 4px;
}
.rca-wrap .rca-tabs li { margin: 0; padding: 0; flex: 0 0 auto; }
.rca-wrap .rca-tabs a {
    display: inline-flex;
    align-items: center;
    padding: 10px 14px;
    font-size: 13.5px;
    font-weight: 500;
    color: var(--rc-text-muted);
    text-decoration: none;
    border-bottom: 2px solid transparent;
    margin-bottom: -1px;
    border-radius: var(--rc-radius-sm) var(--rc-radius-sm) 0 0;
    white-space: nowrap;
    transition: color 0.14s ease, background-color 0.14s ease, border-color 0.14s ease;
}
.rca-wrap .rca-tabs a:hover { color: var(--rc-primary); background: var(--rc-surface); text-decoration: none; }
.rca-wrap .rca-tabs a:focus { outline: none; text-decoration: none; }
.rca-wrap .rca-tabs a:focus-visible {
    outline: 2px solid var(--rc-primary);
    outline-offset: -2px;
    color: var(--rc-primary);
    text-decoration: none;
}
.rca-wrap .rca-tabs a.rca-active {
    color: var(--rc-primary);
    font-weight: 700;
    border-bottom-color: var(--rc-primary);
    background: var(--rc-primary-soft);
}
.rca-wrap .rca-body { padding: 0; }
.rca-wrap .rca-alert {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 11px 14px;
    border-radius: var(--rc-radius-sm);
    border: 1px solid var(--rc-border);
    margin: 0 0 14px;
    font-size: 13.5px;
    line-height: 1.45;
}
.rca-wrap .rca-alert-icon { flex: 0 0 16px; width: 16px; height: 16px; margin-top: 2px; }
.rca-wrap .rca-alert-body { flex: 1 1 auto; min-width: 0; overflow-wrap: anywhere; }
.rca-wrap .rca-alert-success { background: var(--rc-success-bg); border-color: var(--rc-success-border); color: #22543d; }
.rca-wrap .rca-alert-warning { background: var(--rc-warn-bg); border-color: var(--rc-warn-border); color: #7b341e; }
.rca-wrap .rca-alert-danger  { background: var(--rc-danger-bg); border-color: var(--rc-danger-border); color: #742a2a; }
.rca-wrap .rca-alert-info    { background: var(--rc-info-bg); border-color: var(--rc-info-border); color: #2a4365; }
.rca-wrap .rca-card {
    background: var(--rc-bg);
    border: 1px solid var(--rc-border);
    border-radius: var(--rc-radius);
    margin: 0 0 16px;
    box-shadow: var(--rc-shadow-sm);
    overflow: hidden;
}
.rca-wrap .rca-card-warn { border-color: var(--rc-warn-border); border-left: 3px solid var(--rc-warn-bar); }
.rca-wrap .rca-card-danger { border-color: var(--rc-danger-border); border-left: 3px solid var(--rc-danger); }
.rca-wrap .rca-card-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 8px 12px;
    padding: 11px 16px;
    background: var(--rc-surface);
    border-bottom: 1px solid var(--rc-border);
}
.rca-wrap .rca-card-warn .rca-card-head { background: var(--rc-warn-bg); border-bottom-color: var(--rc-warn-border); }
.rca-wrap .rca-card-danger .rca-card-head { background: var(--rc-danger-bg); border-bottom-color: var(--rc-danger-border); }
.rca-wrap .rca-card-title-wrap { display: inline-flex; flex-wrap: wrap; align-items: center; gap: 8px; min-width: 0; }
.rca-wrap .rca-card-title {
    margin: 0;
    padding: 0;
    font-family: inherit;
    font-size: 14px;
    font-weight: 700;
    color: var(--rc-text);
    line-height: 1.3;
    border: 0;
}
.rca-wrap .rca-card-warn .rca-card-title { color: #7b341e; }
.rca-wrap .rca-card-danger .rca-card-title { color: #742a2a; }
.rca-wrap .rca-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 22px;
    height: 20px;
    padding: 0 7px;
    border-radius: 999px;
    font-size: 11.5px;
    font-weight: 700;
    background: var(--rc-primary-soft);
    color: var(--rc-primary);
    font-variant-numeric: tabular-nums;
}
.rca-wrap .rca-pill-muted { background: #edf2f7; color: var(--rc-text-muted); }
.rca-wrap .rca-pill-warn { background: #feebc8; color: var(--rc-warn); }
.rca-wrap .rca-pill-danger { background: #fed7d7; color: var(--rc-danger-text); }
.rca-wrap .rca-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 2px 8px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 700;
    line-height: 1.35;
    white-space: nowrap;
    border: 1px solid transparent;
}
.rca-wrap .rca-badge-warn { background: #fff; color: var(--rc-warn); border-color: var(--rc-warn-border); }
.rca-wrap .rca-badge-danger { background: #fff; color: var(--rc-danger-text); border-color: var(--rc-danger-border); }
.rca-wrap .rca-empty { margin: 0; padding: 12px 16px; font-size: 13px; color: var(--rc-text-subtle); }
.rca-wrap .rca-note {
    margin: 0 0 14px;
    padding: 10px 14px;
    background: var(--rc-surface);
    border: 1px solid var(--rc-border);
    border-radius: var(--rc-radius-sm);
    font-size: 13px;
    color: var(--rc-text-muted);
    line-height: 1.45;
}
.rca-wrap .rca-stat-card {
    display: inline-flex;
    flex-direction: column;
    gap: 4px;
    min-width: 240px;
    max-width: 100%;
    padding: 16px 20px;
    background: var(--rc-bg);
    border: 1px solid var(--rc-border);
    border-radius: var(--rc-radius);
    box-shadow: var(--rc-shadow-sm);
}
.rca-wrap .rca-stat-label {
    font-size: 11.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--rc-text-subtle);
}
.rca-wrap .rca-stat-value {
    font-size: 24px;
    font-weight: 700;
    color: var(--rc-text);
    line-height: 1.2;
    font-variant-numeric: tabular-nums;
}
.rca-wrap .rca-stat-sub { font-size: 12.5px; color: var(--rc-text-muted); }
.rca-wrap .rca-table-wrap { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
.rca-wrap .rca-table {
    width: 100%;
    border-collapse: collapse;
    margin: 0;
    font-size: 13px;
    background: var(--rc-bg);
}
.rca-wrap .rca-table th, .rca-wrap .rca-table td {
    padding: 8px 12px;
    text-align: left;
    vertical-align: middle;
    border-top: 1px solid var(--rc-border);
    color: var(--rc-text);
    line-height: 1.38;
}
.rca-wrap .rca-table thead th {
    border-top: 0;
    border-bottom: 1px solid var(--rc-border);
    background: #fbfdff;
    font-size: 11.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--rc-text-muted);
    white-space: nowrap;
}
.rca-wrap .rca-table tbody tr:first-child td { border-top: 0; }
.rca-wrap .rca-table tbody tr:nth-child(even) td { background: #fafcfe; }
.rca-wrap .rca-table tbody tr:hover td { background: var(--rc-surface-hover); }
.rca-wrap .rca-table th.rca-col-check, .rca-wrap .rca-table td.rca-col-check {
    width: 48px;
    text-align: center;
    padding-left: 8px;
    padding-right: 8px;
}
.rca-wrap .rca-table td input[type="checkbox"],
.rca-wrap .rca-confirm input[type="checkbox"] {
    -webkit-appearance: none;
    appearance: none;
    display: inline-block;
    flex: 0 0 auto;
    width: 16px;
    height: 16px;
    margin: 0;
    padding: 0;
    vertical-align: middle;
    background-color: #ffffff;
    background-position: center;
    background-repeat: no-repeat;
    background-size: 12px 12px;
    border: 1.5px solid var(--rc-border-strong);
    border-radius: 4px;
    line-height: 1;
    cursor: pointer;
    transition: background-color 0.12s ease, border-color 0.12s ease, box-shadow 0.12s ease;
}
.rca-wrap .rca-confirm input[type="checkbox"] { margin: 1px 0 0; }
.rca-wrap .rca-table td input[type="checkbox"]:hover,
.rca-wrap .rca-confirm input[type="checkbox"]:hover { border-color: var(--rc-border-hover); }
.rca-wrap .rca-table td input[type="checkbox"]:focus,
.rca-wrap .rca-confirm input[type="checkbox"]:focus { outline: none; }
.rca-wrap .rca-table td input[type="checkbox"]:focus-visible,
.rca-wrap .rca-confirm input[type="checkbox"]:focus-visible {
    outline: 2px solid var(--rc-primary);
    outline-offset: 2px;
}
.rca-wrap .rca-table td input[type="checkbox"]:checked,
.rca-wrap .rca-confirm input[type="checkbox"]:checked {
    background-color: var(--rc-primary);
    border-color: var(--rc-primary);
    background-image: var(--rc-check-svg);
}
.rca-wrap .rca-table td input[type="checkbox"]:checked:hover,
.rca-wrap .rca-confirm input[type="checkbox"]:checked:hover {
    background-color: var(--rc-primary-hover);
    border-color: var(--rc-primary-hover);
}
.rca-wrap .rca-card-warn .rca-table td input[type="checkbox"]:checked,
.rca-wrap .rca-card-warn .rca-confirm input[type="checkbox"]:checked,
.rca-wrap .rca-action-warn .rca-confirm input[type="checkbox"]:checked {
    background-color: var(--rc-warn-bar);
    border-color: var(--rc-warn-bar);
}
.rca-wrap .rca-card-warn .rca-table td input[type="checkbox"]:checked:hover,
.rca-wrap .rca-card-warn .rca-confirm input[type="checkbox"]:checked:hover,
.rca-wrap .rca-action-warn .rca-confirm input[type="checkbox"]:checked:hover {
    background-color: var(--rc-warn);
    border-color: var(--rc-warn);
}
.rca-wrap .rca-card-danger .rca-table td input[type="checkbox"]:checked,
.rca-wrap .rca-card-danger .rca-confirm input[type="checkbox"]:checked,
.rca-wrap .rca-action-danger .rca-confirm input[type="checkbox"]:checked {
    background-color: var(--rc-danger);
    border-color: var(--rc-danger);
}
.rca-wrap .rca-card-danger .rca-table td input[type="checkbox"]:checked:hover,
.rca-wrap .rca-card-danger .rca-confirm input[type="checkbox"]:checked:hover,
.rca-wrap .rca-action-danger .rca-confirm input[type="checkbox"]:checked:hover {
    background-color: var(--rc-danger-hover);
    border-color: var(--rc-danger-hover);
}
.rca-wrap .rca-card-foot {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 10px 14px;
    padding: 11px 16px;
    background: var(--rc-surface);
    border-top: 1px solid var(--rc-border);
}
.rca-wrap .rca-card-warn .rca-card-foot { background: var(--rc-warn-bg); border-top-color: var(--rc-warn-border); }
.rca-wrap .rca-card-danger .rca-card-foot { background: var(--rc-danger-bg); border-top-color: var(--rc-danger-border); }
.rca-wrap .rca-foot-extra {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px 12px;
    flex: 1 1 260px;
    min-width: 0;
    font-size: 13px;
    color: var(--rc-text-muted);
}
.rca-wrap .rca-foot-extra p { margin: 0; flex: 1 1 100%; font-size: 12.5px; color: var(--rc-text-muted); }
.rca-wrap .rca-action-bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 10px 14px;
    padding: 11px 16px;
    margin: 0 0 16px;
    background: var(--rc-bg);
    border: 1px solid var(--rc-border);
    border-radius: var(--rc-radius);
    box-shadow: var(--rc-shadow-sm);
}
.rca-wrap .rca-action-warn { background: var(--rc-warn-bg); border-color: var(--rc-warn-border); border-left: 3px solid var(--rc-warn-bar); }
.rca-wrap .rca-action-danger { background: var(--rc-danger-bg); border-color: var(--rc-danger-border); border-left: 3px solid var(--rc-danger); }
.rca-wrap .rca-confirm {
    display: inline-flex;
    align-items: flex-start;
    gap: 8px;
    margin: 0;
    max-width: 100%;
    font-family: inherit;
    font-size: 13px;
    font-weight: 500;
    color: var(--rc-text);
    cursor: pointer;
    line-height: 1.38;
}
.rca-wrap .rca-select,
.rca-wrap .rca-input {
    display: inline-block;
    width: auto;
    max-width: 100%;
    min-height: 32px;
    height: auto;
    padding: 5px 9px;
    margin: 2px 0;
    font-family: inherit;
    font-size: 12.5px;
    line-height: 1.35;
    color: var(--rc-text);
    background-color: #ffffff;
    border: 1px solid var(--rc-border-strong);
    border-radius: var(--rc-radius-sm);
    box-shadow: none;
    vertical-align: middle;
}
.rca-wrap .rca-select:hover,
.rca-wrap .rca-input:hover { border-color: var(--rc-border-hover); }
.rca-wrap .rca-input-num { width: 80px; font-variant-numeric: tabular-nums; }
.rca-wrap .rca-select:focus,
.rca-wrap .rca-input:focus {
    outline: none;
    border-color: var(--rc-primary);
    box-shadow: 0 0 0 3px rgba(43, 108, 176, 0.16);
}
.rca-wrap .rca-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    font-family: inherit;
    font-size: 13px;
    font-weight: 600;
    line-height: 1.25;
    padding: 7px 14px;
    min-height: 34px;
    border-radius: var(--rc-radius-sm);
    border: 1px solid transparent;
    cursor: pointer;
    text-decoration: none;
    text-align: center;
    white-space: nowrap;
    margin-left: auto;
    transition: background-color 0.14s ease, border-color 0.14s ease, color 0.14s ease;
}
.rca-wrap .rca-btn:focus-visible { outline: 2px solid var(--rc-primary); outline-offset: 2px; }
.rca-wrap .rca-btn-primary { background: var(--rc-primary); border-color: var(--rc-primary); color: #ffffff; }
.rca-wrap .rca-btn-primary:hover { background: var(--rc-primary-hover); border-color: var(--rc-primary-hover); color: #ffffff; }
.rca-wrap .rca-btn-secondary { background: #ffffff; border-color: var(--rc-border-strong); color: var(--rc-text); }
.rca-wrap .rca-btn-secondary:hover { background: var(--rc-surface-hover); border-color: var(--rc-border-hover); color: var(--rc-text); }
.rca-wrap .rca-btn-warn { background: var(--rc-warn-bar); border-color: var(--rc-warn-bar); color: #ffffff; }
.rca-wrap .rca-btn-warn:hover { background: var(--rc-warn); border-color: var(--rc-warn); color: #ffffff; }
.rca-wrap .rca-btn-danger { background: var(--rc-danger); border-color: var(--rc-danger); color: #ffffff; }
.rca-wrap .rca-btn-danger:hover { background: var(--rc-danger-hover); border-color: var(--rc-danger-hover); color: #ffffff; }
@media (max-width: 640px) {
    .rca-wrap .rca-tabs { flex-wrap: wrap; gap: 4px; padding-bottom: 6px; }
    .rca-wrap .rca-tabs a { margin-bottom: 0; padding: 8px 10px; font-size: 13px; border-radius: var(--rc-radius-sm); border: 1px solid transparent; border-bottom-width: 2px; }
    .rca-wrap .rca-tabs a.rca-active { border-color: var(--rc-primary-border); border-bottom-color: var(--rc-primary); }
    .rca-wrap .rca-card-head { padding: 10px 12px; }
    .rca-wrap .rca-card-foot, .rca-wrap .rca-action-bar { flex-direction: column; align-items: stretch; padding: 11px 12px; }
    .rca-wrap .rca-foot-extra { flex-basis: auto; }
    .rca-wrap .rca-btn { width: 100%; margin-left: 0; min-height: 40px; white-space: normal; }
    .rca-wrap .rca-foot-extra .rca-select { width: 100%; }
    .rca-wrap .rca-stat-card { display: flex; width: 100%; }
    .rca-wrap .rca-table th, .rca-wrap .rca-table td { padding: 7px 9px; font-size: 12.5px; }
}
@media (prefers-reduced-motion: reduce) {
    .rca-wrap *, .rca-wrap *::before, .rca-wrap *::after { transition: none !important; animation: none !important; }
}
</style>
CSS;
}

/** Tom visual da ação: separa exclusão/risco de cobrança duplicada e ações de impacto financeiro das comuns. */
function seixastecrc_tom(string $acao): string
{
    return match ($acao) {
        'cliente_excluir', 'operacao_liberar', 'importacao_descartar' => 'danger',
        'cliente_esquecer', 'dominio_mover', 'movimento_liberar', 'recorrente_dominio', 'recorrente_produto', 'operacao_confirmar', 'servico_desvincular', 'servico_vincular', 'importacao_retomar' => 'warn',
        default => '',
    };
}

function seixastecrc_aviso(string $tipo, string $texto): string
{
    $icone = match ($tipo) {
        'success' => '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
        'danger' => '<circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/>',
        'warning' => '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
        default => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
    };
    $role = in_array($tipo, ['danger', 'warning'], true) ? 'alert' : 'status';
    return '<div class="rca-alert rca-alert-' . seixastecrc_e($tipo) . '" role="' . $role . '">'
        . '<svg class="rca-alert-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $icone . '</svg>'
        . '<div class="rca-alert-body">' . seixastecrc_e($texto) . '</div></div>';
}

function seixastecrc_dia($timestamp): string
{
    return is_numeric($timestamp) ? date('d/m/Y', (int) $timestamp) : '-';
}

/** $linhas: id => [marcado, célula, ...]; marcado nulo não oferece seleção. Células são texto, ou ['html' => ...] já escapado. */
function seixastecrc_tabela(string $titulo, string $acao, string $botao, array $colunas, array $linhas, string $extra = ''): void
{
    $tom = seixastecrc_tom($acao);
    $qtd = count($linhas);
    $selo = $tom === 'danger' ? '<span class="rca-badge rca-badge-danger">Ação crítica</span>'
        : ($tom === 'warn' ? '<span class="rca-badge rca-badge-warn">Atenção</span>' : '');
    $classeCard = 'rca-card' . ($tom ? " rca-card-$tom" : '');
    $classePill = 'rca-pill' . ($qtd === 0 ? ' rca-pill-muted' : ($tom ? " rca-pill-$tom" : ''));
    $classeBtn = 'rca-btn ' . ($tom === 'danger' ? 'rca-btn-danger' : ($tom === 'warn' ? 'rca-btn-warn' : 'rca-btn-primary'));

    echo '<section class="' . $classeCard . '"><div class="rca-card-head"><div class="rca-card-title-wrap"><h3 class="rca-card-title">' . seixastecrc_e($titulo) . '</h3><span class="' . $classePill . '">' . $qtd . '</span></div>' . $selo . '</div>';
    if (!$linhas) {
        echo '<p class="rca-empty">Nada a fazer.</p></section>';
        return;
    }
    echo '<form method="post">' . generate_token() . '<input type="hidden" name="acao" value="' . $acao . '">';
    echo '<div class="rca-table-wrap"><table class="rca-table"><thead><tr><th scope="col" class="rca-col-check">Usar</th>';
    foreach ($colunas as $c) {
        echo '<th scope="col">' . seixastecrc_e($c) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($linhas as $id => $celulas) {
        $marcado = array_shift($celulas);
        echo '<tr><td class="rca-col-check">' . ($marcado === null ? '-' : '<input type="checkbox" name="itens[]" value="' . seixastecrc_e($id) . '" aria-label="Selecionar ' . seixastecrc_e(seixastecrc_sem_marca((string) $id)) . '"' . ($marcado ? ' checked' : '') . '>') . '</td>';
        foreach ($celulas as $c) {
            echo '<td>' . (is_array($c) ? $c['html'] : seixastecrc_e($c)) . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div><div class="rca-card-foot">';
    if ($extra !== '') {
        echo '<div class="rca-foot-extra">' . $extra . '</div>';
    }
    echo '<button type="submit" class="' . $classeBtn . '">' . seixastecrc_e($botao) . '</button></div></form></section>';
}

function seixastecrc_confirmo(string $texto): string
{
    return '<label class="rca-confirm"><input type="checkbox" name="confirmo" value="1"> <span>' . seixastecrc_e($texto) . '</span></label>';
}

/** Quantas das cobranças mais novas ainda não viraram renovação. */
function seixastecrc_a_renovar(string $id, bool $tem): array|string
{
    return $tem ? ['html' => '<input type="number" min="0" name="renovar[' . seixastecrc_e($id) . ']" class="form-control input-inline rca-input rca-input-num" aria-label="Cobranças ainda não renovadas">'] : '-';
}

function seixastecrc_acao(string $acao, string $botao, string $confirmacao = ''): void
{
    $tom = seixastecrc_tom($acao);
    $classeForm = 'rca-action-bar' . ($tom ? " rca-action-$tom" : '');
    $classeBtn = 'rca-btn ' . ($tom === 'danger' ? 'rca-btn-danger' : ($tom === 'warn' ? 'rca-btn-warn' : 'rca-btn-secondary'));
    echo '<form method="post" class="' . $classeForm . '">' . generate_token() . '<input type="hidden" name="acao" value="' . $acao . '">';
    if ($confirmacao !== '') {
        echo seixastecrc_confirmo($confirmacao);
    }
    echo '<button type="submit" class="' . $classeBtn . '">' . seixastecrc_e($botao) . '</button></form>';
}

function seixastecrc_lista(string $nome, array $opcoes, string $rotulo): string
{
    $h = '<select name="' . seixastecrc_e($nome) . '" class="form-control input-inline rca-select" aria-label="' . seixastecrc_e($rotulo) . '">';
    foreach ($opcoes as $valor => $texto) {
        $h .= '<option value="' . seixastecrc_e($valor) . '">' . seixastecrc_e($texto) . '</option>';
    }
    return "$h</select>";
}

function seixastecrc_pagamentos(): string
{
    $m = Rc::whmcs('GetPaymentMethods')['paymentmethods']['paymentmethod'] ?? [];
    return seixastecrc_lista('pagamento', array_column($m, 'displayname', 'module'), 'Forma de pagamento');
}

function seixastecrc_mudancas(array $m): array
{
    $nomes = ['register' => 'registro', 'renew' => 'renovação', 'transfer' => 'transferência', 'redemption' => 'resgate'];
    return ['html' => implode('<br>', array_map(fn($x) => seixastecrc_e(sprintf('%s %s%s: %.2f para %.2f %s', $nomes[$x[0]] ?? $x[0], $x[1], isset($nomes[$x[0]]) ? ' ano(s)' : '', $x[2], $x[3], $x[4] ?? '')), $m))];
}

function seixastecrc_aba_inicio(Api $api): void
{
    $api->get('customers/search.json', ['no-of-records' => 10, 'page-no' => 1]);
    echo seixastecrc_aviso('success', 'Conexão com a ResellerClub em funcionamento.');
    if (!Rc::ligado('saldo')) {
        echo '<p class="rca-note">Consulta de saldo desligada na configuração do addon.</p>';
        return;
    }
    $s = Rotinas::saldo($api);
    echo '<div class="rca-stat-card"><span class="rca-stat-label">Saldo</span><strong class="rca-stat-value">' . seixastecrc_e(sprintf('%s %.2f', $s['moeda'], $s['valor'])) . '</strong><span class="rca-stat-sub">bloqueado: ' . seixastecrc_e(sprintf('%.2f', $s['bloqueado'])) . '</span></div>';
}

function seixastecrc_aba_clientes(Api $api): void
{
    $c = (new Clientes($api))->comparar();
    $linhas = [];
    foreach ($c['importar'] as $id => $x) {
        $linhas[seixastecrc_marca($id, $x)] = [false, $x['customer.name'] ?? '', $x['customer.username'], $x['customer.company'] ?? ''];
    }
    seixastecrc_tabela('Só na ResellerClub', 'cliente_importar', 'Criar no WHMCS', ['Nome', 'E-mail', 'Empresa'], $linhas);
    $linhas = [];
    foreach ($c['confirmar'] as $id => $x) {
        $linhas[seixastecrc_marca($id, $x)] = [false, "#{$x['id']} {$x['firstname']} {$x['lastname']}", $x['email'], $x['conta']];
    }
    seixastecrc_tabela('Mesmo e-mail nos dois sistemas, sem vínculo', 'cliente_vincular', 'Confirmar que são a mesma pessoa', ['Cliente no WHMCS', 'E-mail', 'Conta na ResellerClub'], $linhas,
        $linhas ? '<p>Confirme só depois de conferir o cadastro: o vínculo dá ao cliente do WHMCS acesso ao painel dessa conta.</p>' : '');
    $linhas = [];
    foreach ($c['exportar'] as $id => $x) {
        $linhas[seixastecrc_marca($id, $x)] = [false, "{$x['firstname']} {$x['lastname']}", $x['email']];
    }
    seixastecrc_tabela('Só no WHMCS', 'cliente_exportar', 'Criar na ResellerClub', ['Nome', 'E-mail'], $linhas);
    $linhas = [];
    foreach (Clientes::orfaos() as $id => $x) {
        $linhas[seixastecrc_marca($id, $x)] = [false, "#$id", $x['customer']];
    }
    if ($linhas) {
        $colunas = ['Cliente excluído do WHMCS', 'Conta na ResellerClub'];
        seixastecrc_tabela('Clientes excluídos do WHMCS e ainda vinculados', 'cliente_excluir', 'Excluir a conta na ResellerClub', $colunas, $linhas, seixastecrc_confirmo('Excluir de vez a conta na ResellerClub'));
        seixastecrc_tabela('Descartar vínculo de cliente excluído', 'cliente_esquecer', 'Remover só o vínculo local', $colunas, $linhas, seixastecrc_confirmo('Manter a conta como está na ResellerClub'));
    }
}

function seixastecrc_aba_dominios(Api $api): void
{
    $d = new Dominios($api);
    $linhas = [];
    foreach ($d->faltantes() as $id => $x) {
        $linhas[seixastecrc_marca($id, $x)] = [false, $id, $x['email'], $x['cliente'] ? "#{$x['cliente']}" : 'importe ou confirme o cliente antes', $x['status'], seixastecrc_dia($x['expira'])];
    }
    seixastecrc_tabela('Domínios fora do WHMCS', 'dominio_importar', 'Importar sem gerar fatura', ['Domínio', 'Cliente na ResellerClub', 'Cliente no WHMCS', 'Situação', 'Expira'], $linhas, $linhas ? seixastecrc_pagamentos() : '');

    $linhas = [];
    foreach ($d->donosDivergentes() as $id => $x) {
        $linhas[seixastecrc_marca($id, $x)] = [false, $id, $x['email'], $x['emailWhmcs'], implode(', ', $x['produtos']) ?: 'nenhum encontrado'];
    }
    seixastecrc_tabela('Dono diferente nos dois sistemas', 'dominio_mover', 'Mover na ResellerClub para o dono do WHMCS', ['Domínio', 'Dono na ResellerClub', 'Dono no WHMCS', 'Produtos que vão junto'], $linhas,
        seixastecrc_confirmo('Mover também todos os outros produtos destes domínios'));

    $linhas = [];
    foreach (Dominios::movimentos() as $id => $x) {
        $linhas[seixastecrc_marca($id, $x)] = [false, $id, $x['origem'], $x['destino']];
    }
    if ($linhas) {
        seixastecrc_tabela('Movimentações enviadas', 'movimento_liberar', 'Encerrar', ['Domínio', 'Conta de origem', 'Conta de destino'], $linhas,
            seixastecrc_confirmo('Conferi no painel que a movimentação terminou ou que não vai mais acontecer'));
    }

    $linhas = [];
    foreach ($d->raa() as $x) {
        $linhas[seixastecrc_marca($x['pedido'], $x)] = [false, $x['dominio'], $x['email'], $x['status']];
    }
    seixastecrc_tabela('Verificação de titular (RAA)', 'raa', 'Reenviar verificação', ['Domínio', 'Cliente', 'Situação'], $linhas);

    $linhas = [];
    foreach ($d->transferencias() as $x) {
        $linhas[seixastecrc_marca($x['pedido'] ?: "sem pedido {$x['id']}", $x)] = [$x['autorizavel'] ? false : null, $x['dominio'], $x['status'], $x['acao']];
    }
    seixastecrc_tabela('Transferências pendentes', 'rfa', 'Reenviar autorização', ['Domínio', 'Situação na ResellerClub', 'Etapa'], $linhas);
    if ($linhas) {
        seixastecrc_acao('transferencias', 'Ativar no WHMCS as concluídas');
    }
}

function seixastecrc_aba_tlds(Api $api): void
{
    $p = new Precos($api);
    $linhas = [];
    foreach ($p->diferencasTlds() as $tld => $x) {
        $linhas[seixastecrc_marca($tld, $x)] = [!$x['alerta'], ".$tld", seixastecrc_mudancas($x['mudancas']), $x['aviso']];
    }
    seixastecrc_tabela('Preços diferentes', 'tld_atualizar', 'Aplicar no WHMCS', ['TLD', 'Mudanças', 'Aviso'], $linhas);
    seixastecrc_acao('recorrente_dominio', 'Recalcular recorrentes', 'Atualizar também o valor de renovação de todos os domínios ativos');

    $linhas = [];
    foreach ($p->promocoes() as $i => $x) {
        $linhas[] = '<tr><td>' . implode('</td><td>', array_map('seixastecrc_e', [$x['productkey'], $x['actiontype'] ?? '', $x['period'] ?? '', $x['customerprice'] ?? '', seixastecrc_dia($x['endtime'] ?? null)])) . '</td></tr>';
    }
    echo '<section class="rca-card"><div class="rca-card-head"><div class="rca-card-title-wrap"><h3 class="rca-card-title">Promoções vigentes</h3><span class="rca-pill' . ($linhas ? '' : ' rca-pill-muted') . '">' . count($linhas) . '</span></div></div>'
        . ($linhas ? '<div class="rca-table-wrap"><table class="rca-table"><thead><tr><th scope="col">Produto</th><th scope="col">Ação</th><th scope="col">Período</th><th scope="col">Preço ao cliente</th><th scope="col">Até</th></tr></thead><tbody>' . implode('', $linhas) . '</tbody></table></div>' : '<p class="rca-empty">Nenhuma.</p>') . '</section>';

    $linhas = [];
    foreach ($p->tldsForaDoWhmcs() as $tld => $x) {
        $anos = Rc::anosPadrao($tld);
        $linhas[seixastecrc_marca($tld, $x)] = [false, ".$tld", $anos, sprintf('%.2f', $x['register'][$anos]), sprintf('%.2f', $x['renew'][$anos]), isset($x['transfer'][$anos]) ? sprintf('%.2f', $x['transfer'][$anos]) : '-'];
    }
    echo '<p class="rca-note">O TLD nasce só com o menor período e sem proteção de identidade. Confira no painel os anos permitidos e se o TLD aceita a proteção antes de ligar o resto em Configurações.</p>';
    if ($p->semPrecoInicial) {
        echo seixastecrc_aviso('info', 'Sem preço na ResellerClub para o menor período (2 anos no .ai, 1 nos demais), por isso fora da lista abaixo. Cadastre o preço no painel ou crie o TLD à mão: .' . implode(', .', $p->semPrecoInicial));
    }
    seixastecrc_tabela('TLDs fora do WHMCS', 'tld_criar', 'Criar no WHMCS', ['TLD', 'Anos', 'Registro', 'Renovação', 'Transferência'], $linhas);
}

function seixastecrc_aba_produtos(Api $api): void
{
    $p = new Precos($api);
    $linhas = [];
    foreach ($p->diferencasProdutos() as $id => $x) {
        $linhas[seixastecrc_marca($id, $x)] = [!$x['alerta'], $x['nome'], seixastecrc_mudancas($x['mudancas']), $x['aviso']];
    }
    seixastecrc_tabela('Preços diferentes', 'produto_atualizar', 'Aplicar no WHMCS', ['Produto', 'Mudanças', 'Aviso'], $linhas);
    seixastecrc_acao('recorrente_produto', 'Recalcular recorrentes', 'Atualizar também o valor de renovação de todos os serviços ativos');

    $existentes = Precos::existentes();
    $linhas = [];
    foreach (array_diff_key($p->planos(), array_filter($existentes, fn($pid) => $pid === 0)) as $id => $x) {
        $linhas[seixastecrc_marca($id, $x)] = [false, $x['nome'] . (isset($existentes[$id]) ? " (completar o produto #{$existentes[$id]}: falta a opção de contas)" : ''), ['html' => implode('<br>', array_map(fn($m, $v) => seixastecrc_e(sprintf('%d mês(es): %.2f', $m, $v)), array_keys($x['precos']), $x['precos']))]];
    }
    seixastecrc_tabela('Planos sem produto no WHMCS', 'produto_criar', 'Criar como produto oculto', ['Plano', 'Preço por período'], $linhas,
        seixastecrc_lista('grupo', Capsule::table('tblproductgroups')->pluck('name', 'id')->all(), 'Grupo de produtos'));
}

function seixastecrc_aba_servicos(Api $api): void
{
    $linhas = [];
    $tipos = ['criar' => 'contratação', 'renovar' => 'renovação', 'encerrar' => 'exclusão', 'contas' => 'mudança de contas', 'adicional' => 'adicional'];
    foreach (Pedidos::pendentes() as $id => $x) {
        $linhas[$id] = [false, "#{$x['servico']}", $x['vinculo'] ?: '-', $tipos[$x['tipo']] . ' ' . ($x['alvo'] ?? $x['dominio'] ?? ''), $x['desde']];
    }
    $colunas = ['Serviço', 'Pedido', 'Operação', 'Desde'];
    if ($linhas) {
        echo seixastecrc_aviso('warning', 'Confira cada operação no painel da ResellerClub antes de resolver. Liberar uma operação que aconteceu permite cobrá-la de novo.');
        seixastecrc_tabela('Operações sem confirmação', 'operacao_confirmar', 'Aconteceu na ResellerClub', $colunas, $linhas, seixastecrc_confirmo('Conferi no painel da ResellerClub'));
        seixastecrc_tabela('Liberar operação que não aconteceu', 'operacao_liberar', 'Não aconteceu: liberar nova tentativa', $colunas, $linhas, seixastecrc_confirmo('Conferi no painel da ResellerClub'));
    }

    $linhas = [];
    foreach (Importacoes::abertas() as $id => $x) {
        $linhas[seixastecrc_marca($id, $x)] = [false, $id, $x['ordem'] ? "#{$x['ordem']}" : 'não registrado', ($x['dados']['o'] ?? $x['dados']['d'] ?? [])['status'] ?? '-', seixastecrc_dia(($x['dados']['o'] ?? $x['dados']['d'] ?? [])['expira'] ?? null),
            $x['faturas'] ? '#' . implode(', #', $x['faturas']) : '-', seixastecrc_a_renovar($id, (bool) $x['faturas'])];
    }
    if ($linhas) {
        seixastecrc_tabela('Importações incompletas', 'importacao_retomar', 'Retomar', ['Item', 'Pedido no WHMCS', 'Situação na ResellerClub', 'Expira', 'Cobranças', 'Ainda não renovadas'], $linhas);
        seixastecrc_tabela('Descartar importação', 'importacao_descartar', 'Descartar registro', ['Item', 'Pedido no WHMCS', 'Situação na ResellerClub', 'Expira', 'Cobranças'], array_map(fn($l) => array_slice($l, 0, -1), $linhas), seixastecrc_confirmo('Já cancelei ou excluí no WHMCS o pedido incompleto, se havia'));
    }

    $r = (new Pedidos($api))->semVinculo();
    foreach ($r['erros'] as $e) {
        echo seixastecrc_aviso('warning', $e);
    }
    $linhas = [];
    foreach ($r['pedidos'] as $id => $x) {
        $destinos = [];
        foreach ($x['servicos'] as $s) {
            $destinos["s:$s"] = "Serviço existente #$s" . ($x['faturas'][$s] ? ' (cobranças: #' . implode(', #', $x['faturas'][$s]) . ')' : '');
        }
        foreach ($x['cliente'] && !$x['servicos'] ? $x['produtos'] : [] as $pid => $nome) {
            $destinos["p:$pid"] = "Novo serviço: $nome";
        }
        $linhas[seixastecrc_marca($id, $x)] = [false, $x['dominio'], $x['rotulo'], $x['email'], seixastecrc_dia($x['expira']),
            $destinos ? ['html' => seixastecrc_lista("destino[$id]", $destinos, 'Destino') . ' ' . seixastecrc_lista("ciclo[$id]", array_combine(array_keys(Rc::CICLOS), ['Mensal', 'Trimestral', 'Semestral', 'Anual', 'Bienal', 'Trienal']), 'Ciclo do novo serviço')
                    . ($x['planos'] ? ' ' . seixastecrc_lista("plano[$id]", ['' => 'Plano atual do pedido na ResellerClub'] + array_combine($x['planos'], array_map(fn($p) => "Plano $p", $x['planos'])), 'Plano atual do pedido na ResellerClub') : '')]
                : ($x['cliente'] ? 'crie antes o produto desta família' : 'importe ou confirme o cliente antes'),
            Rc::ehEmail($x['familia']) ? ['html' => '<input type="number" min="1" name="contas[' . (int) $id . ']" class="form-control input-inline rca-input rca-input-num" aria-label="Contas atuais">']
                : (str_starts_with($x['familia'], 'cloudsites/') ? ['html' => seixastecrc_lista("adicionais[$id]", ['' => 'Informe'] + Pedidos::ADICIONAIS_ATUAIS, 'Adicionais atuais')] : '-'),
            seixastecrc_a_renovar((string) $id, (bool) array_filter($x['faturas']))];
    }
    seixastecrc_tabela('Pedidos da ResellerClub sem serviço vinculado', 'servico_vincular', 'Vincular sem gerar fatura', ['Domínio', 'Produto', 'Cliente', 'Expira', 'Destino', 'Contas ou adicionais atuais', 'Cobranças ainda não renovadas'], $linhas,
        $linhas ? '<p>Antes de vincular, confira no painel se o plano do pedido é o mesmo do produto. O addon não confere isso.</p>' . seixastecrc_pagamentos() : '');

    $mudaram = $todos = [];
    foreach (Pedidos::vinculos() as $id => $v) {
        $todos[seixastecrc_marca($id, $v)] = [false, "#$id", $v['domain'] ?? 'serviço excluído', $v['pedido']];
        if ($v['donoMudou'] && $v['userid']) {
            $mudaram[seixastecrc_marca($id, $v)] = [false, "#$id", $v['domain'], $v['pedido'], "#{$v['cliente']}", "#{$v['userid']}"];
        }
    }
    if ($mudaram) {
        seixastecrc_tabela('Serviços que mudaram de cliente', 'dono_reconciliar', 'Conferir e aceitar o novo dono', ['Serviço', 'Domínio', 'Pedido', 'Cliente anterior', 'Cliente atual'], $mudaram);
    }
    seixastecrc_tabela('Serviços vinculados', 'servico_desvincular', 'Remover vínculo local', ['Serviço', 'Domínio', 'Pedido'], $todos, seixastecrc_confirmo('Remover só o registro local; nada muda na ResellerClub'));
}
