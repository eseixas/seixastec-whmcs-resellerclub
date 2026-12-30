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
        'version' => '1.3.0',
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

    echo '<ul class="nav nav-tabs admin-tabs">';
    foreach ($abas as $id => $nome) {
        echo '<li class="' . ($id === $aba ? 'active' : '') . '"><a href="' . seixastecrc_e("$link&aba=$id") . '">' . $nome . '</a></li>';
    }
    echo '</ul><div style="padding:15px 0">';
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
    echo '</div>';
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

function seixastecrc_aviso(string $tipo, string $texto): string
{
    return '<div class="alert alert-' . $tipo . '">' . seixastecrc_e($texto) . '</div>';
}

function seixastecrc_dia($timestamp): string
{
    return is_numeric($timestamp) ? date('d/m/Y', (int) $timestamp) : '-';
}

/** $linhas: id => [marcado, célula, ...]; marcado nulo não oferece seleção. Células são texto, ou ['html' => ...] já escapado. */
function seixastecrc_tabela(string $titulo, string $acao, string $botao, array $colunas, array $linhas, string $extra = ''): void
{
    echo '<h3>' . seixastecrc_e($titulo) . '</h3>';
    if (!$linhas) {
        echo '<p>Nada a fazer.</p>';
        return;
    }
    echo '<form method="post">' . generate_token() . '<input type="hidden" name="acao" value="' . $acao . '">';
    echo '<table class="table table-striped table-condensed"><thead><tr><th scope="col">Usar</th>';
    foreach ($colunas as $c) {
        echo '<th scope="col">' . seixastecrc_e($c) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($linhas as $id => $celulas) {
        $marcado = array_shift($celulas);
        echo '<tr><td>' . ($marcado === null ? '-' : '<input type="checkbox" name="itens[]" value="' . seixastecrc_e($id) . '" aria-label="Selecionar ' . seixastecrc_e(seixastecrc_sem_marca((string) $id)) . '"' . ($marcado ? ' checked' : '') . '>') . '</td>';
        foreach ($celulas as $c) {
            echo '<td>' . (is_array($c) ? $c['html'] : seixastecrc_e($c)) . '</td>';
        }
        echo '</tr>';
    }
    echo "</tbody></table>$extra <button type=\"submit\" class=\"btn btn-primary\">" . seixastecrc_e($botao) . '</button></form>';
}

function seixastecrc_confirmo(string $texto): string
{
    return '<label><input type="checkbox" name="confirmo" value="1"> ' . seixastecrc_e($texto) . '</label>';
}

/** Quantas das cobranças mais novas ainda não viraram renovação. */
function seixastecrc_a_renovar(string $id, bool $tem): array|string
{
    return $tem ? ['html' => '<input type="number" min="0" name="renovar[' . seixastecrc_e($id) . ']" class="form-control input-inline" style="width:80px" aria-label="Cobranças ainda não renovadas">'] : '-';
}

function seixastecrc_acao(string $acao, string $botao, string $confirmacao = ''): void
{
    echo '<form method="post" style="margin:15px 0">' . generate_token() . '<input type="hidden" name="acao" value="' . $acao . '">';
    if ($confirmacao !== '') {
        echo seixastecrc_confirmo($confirmacao) . ' ';
    }
    echo '<button type="submit" class="btn btn-default">' . seixastecrc_e($botao) . '</button></form>';
}

function seixastecrc_lista(string $nome, array $opcoes, string $rotulo): string
{
    $h = '<select name="' . seixastecrc_e($nome) . '" class="form-control input-inline" aria-label="' . seixastecrc_e($rotulo) . '">';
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
        echo '<p>Consulta de saldo desligada na configuração do addon.</p>';
        return;
    }
    $s = Rotinas::saldo($api);
    echo '<p>Saldo: <strong>' . seixastecrc_e(sprintf('%s %.2f', $s['moeda'], $s['valor'])) . '</strong> (bloqueado: ' . seixastecrc_e(sprintf('%.2f', $s['bloqueado'])) . ')</p>';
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
    echo '<h3>Promoções vigentes</h3>' . ($linhas ? '<table class="table table-condensed"><tr><th scope="col">Produto</th><th scope="col">Ação</th><th scope="col">Período</th><th scope="col">Preço ao cliente</th><th scope="col">Até</th></tr>' . implode('', $linhas) . '</table>' : '<p>Nenhuma.</p>');

    $linhas = [];
    foreach ($p->tldsForaDoWhmcs() as $tld => $x) {
        $anos = Rc::anosPadrao($tld);
        $linhas[seixastecrc_marca($tld, $x)] = [false, ".$tld", $anos, sprintf('%.2f', $x['register'][$anos]), sprintf('%.2f', $x['renew'][$anos]), isset($x['transfer'][$anos]) ? sprintf('%.2f', $x['transfer'][$anos]) : '-'];
    }
    echo '<p>O TLD nasce só com o menor período e sem proteção de identidade. Confira no painel os anos permitidos e se o TLD aceita a proteção antes de ligar o resto em Configurações.</p>';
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
            Rc::ehEmail($x['familia']) ? ['html' => '<input type="number" min="1" name="contas[' . (int) $id . ']" class="form-control input-inline" style="width:80px" aria-label="Contas atuais">']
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
