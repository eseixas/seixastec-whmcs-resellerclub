<?php
namespace SeixasTec\Rc;

/** Tarefas do cron diário. Cada uma só roda se estiver ligada na configuração. */
class Rotinas
{
    public static function saldo(Api $api): array
    {
        if (!Rc::ligado('saldo')) {
            throw new \RuntimeException('Consulta de saldo desligada na configuração do addon.');
        }
        $r = $api->get('billing/reseller-balance.json', ['reseller-id' => $api->usuario()]);
        if (!is_numeric($r['sellingcurrencybalance'] ?? null)) {
            throw new ApiException('Saldo ausente na resposta da ResellerClub.', 1);
        }
        return ['valor' => (float) $r['sellingcurrencybalance'], 'bloqueado' => (float) ($r['sellingcurrencylockedbalance'] ?? 0), 'moeda' => (string) ($r['sellingcurrencysymbol'] ?? '')];
    }

    public static function diaria(Api $api): void
    {
        Rc::exclusivo('admin', fn() => self::executar($api), 300);
    }

    private static function executar(Api $api): void
    {
        $avisos = [];
        $executar = function (string $nome, callable $f) use (&$avisos) {
            try {
                if ($texto = $f()) {
                    $avisos[] = "$nome: $texto";
                }
            } catch (\Throwable $e) {
                $avisos[] = "$nome: falhou. " . $e->getMessage();
            }
        };
        $executar('Operações aguardando conferência', fn() => implode(', ', array_map(fn($o) => "serviço #{$o['servico']} ({$o['tipo']})", Pedidos::pendentes())));
        $executar('Importações incompletas', fn() => implode(', ', array_column(Importacoes::abertas(), 'chave')));
        $executar('Domínios em movimentação', fn() => implode(', ', array_keys(Dominios::movimentos())));
        $executar('Clientes excluídos do WHMCS', fn() => (new Clientes($api))->concluirExclusoes());
        $limite = Rc::config('saldo_minimo');
        if ($limite !== '' && Rc::ligado('saldo')) {
            $executar('Saldo', function () use ($api, $limite) {
                $s = self::saldo($api);
                return $s['valor'] < (float) str_replace(',', '.', $limite) ? sprintf('%s %.2f, abaixo do limite de %s', $s['moeda'], $s['valor'], $limite) : '';
            });
        }
        if (Rc::ligado('cron_raa')) {
            $executar('Verificação de titular pendente', fn() => implode(', ', array_column((new Dominios($api))->raa(), 'dominio')));
        }
        if (Rc::ligado('cron_transferencia')) {
            $executar('Transferências ativadas', fn() => implode(', ', (new Dominios($api))->concluirTransferencias()));
        }
        $precos = new Precos($api);
        if (Rc::ligado('cron_precos')) {
            $executar('Preços de domínio', fn() => self::aplicar($precos->diferencasTlds(), fn($tld, $d) => $precos->gravarTld($tld, $d['novo'], antes: $d['antes'])));
        }
        if (Rc::ligado('cron_produtos')) {
            $executar('Preços de produto', fn() => self::aplicar($precos->diferencasProdutos(), fn($id, $d) => $precos->gravarProduto($d)));
        }
        if ($avisos) {
            logActivity('SeixasTec ResellerClub: ' . implode(' | ', $avisos));
            Rc::whmcs('SendAdminEmail', ['type' => 'system', 'customsubject' => 'ResellerClub: avisos da rotina diária',
                'custommessage' => '<ul><li>' . implode('</li><li>', array_map(fn($a) => htmlspecialchars($a, ENT_QUOTES), $avisos)) . '</li></ul>']);
        }
    }

    private static function aplicar(array $diferencas, callable $gravar): string
    {
        $feitos = $retidos = $falhas = [];
        foreach ($diferencas as $chave => $d) {
            if ($d['alerta']) {
                $retidos[] = $chave;
                continue;
            }
            try {
                $gravar($chave, $d);
                $feitos[] = $chave;
            } catch (\Throwable $e) {
                $falhas[] = "$chave ({$e->getMessage()})";
            }
        }
        return trim(($feitos ? 'atualizados ' . implode(', ', $feitos) . '. ' : '') . ($retidos ? 'retidos para revisão manual ' . implode(', ', $retidos) . '. ' : '') . ($falhas ? 'falharam ' . implode(', ', $falhas) : ''));
    }
}
