---
title: Addon SeixasTec ResellerClub para WHMCS
date: 2026-12-29
versao: 1.3.1
status: 1.3.1 em produção; compra e encerramento corrigidos na 1.3.0 testados só com API simulada; criar caixa com sucesso, senhas e renovação ainda sem teste na API real
tags: [whmcs, resellerclub, addon]
---
# Addon SeixasTec ResellerClub

Um pacote com duas partes: o addon (`modules/addons/seixastecrc`) e o módulo de provisionamento (`modules/servers/seixastecrc`). Código próprio, escrito a partir da documentação pública da ResellerClub e do WHMCS.

> [!warning] Contratação e renovação ainda sem teste na API real
> Em produção só foram conferidas consultas de clientes, domínios e serviços, a movimentação de um domínio, a listagem de contas de e-mail e, na 1.1.1, o botão do painel, aberto pelo titular. Na 1.2.0, criar encaminhamento, mudar destinos, suspender, reativar e excluir foram feitos na API real com uma conta só de encaminhamento; criar caixa, redefinir e trocar senha, não. Os testes automáticos simulam a API da ResellerClub e a do WHMCS. O primeiro uso deve seguir a ordem de [Validação](#validação), começando pelas telas de leitura.

## Documentação

| Arquivo | Conteúdo |
| --- | --- |
| Este README | Instalação, atualização, validação, migração, reversão e solução de pendências |
| [docs/arquitetura.md](docs/arquitetura.md) | Componentes, tabelas, ganchos, cron e regras de segurança do código |
| [docs/revisao.md](docs/revisao.md) | Revisões do Codex e do Gemini e limites delas |
| [docs/catalogo-resellerclub-mods.md](docs/catalogo-resellerclub-mods.md) | Módulos comerciais comparados com a API |
| [CHANGELOG.md](CHANGELOG.md) | Mudanças por versão |

## O que substitui

| Módulo atual | Onde está neste addon |
| --- | --- |
| RC & LB Tools | Abas Início, Clientes, Domínios e Preços de TLD, ganchos de cliente e cron |
| RCM Core Console | Abas Produtos e Serviços, preços, modelo de boas-vindas, widget |
| Enterprise/Business Email | Módulo de provisionamento e gerenciamento das contas na área do cliente |
| Cloud Hosting | Módulo de provisionamento, com CPU e RAM adicionais |
| Reseller Bulk Hosting | Módulo de provisionamento (Linux, EUA e Índia) |

## O que ficou de fora

| Função | Motivo |
| --- | --- |
| Consulta de disponibilidade (API Whois Server) | O WHMCS já consulta pelo registrador: Domain Pricing > Lookup Provider |
| Mover domínios entre sub-revendas | A conta usa clientes diretos; não encontrei esse uso |
| Sobrescrever nameservers | Está desligado hoje e o WHMCS tem nameservers padrão |
| Resposta automática, catch-all, listas, aliases e armazenamento extra de e-mail | Fora do escopo |
| Remover CPU/RAM adicional | A documentação não descreve o campo com o ID do adicional |
| Trocar o plano de Cloud Hosting | Não localizei método na API |
| Trocar o plano de Reseller Hosting | A API exige um prazo novo em meses inteiros ([documentação](https://manage.resellerclub.com/kb/answer/1322)), e o WHMCS cobra só a diferença até o vencimento: a revenda pagaria os meses a mais |
| Reseller Hosting Windows, SSL, VPS, Titan e demais módulos do catálogo | Não estão no seu WHMCS |

## Decisões de segurança e custo

- Não há segunda chave: o addon lê Reseller ID e API Key do registrador ResellerClub do WHMCS. Corrigir a chave ali corrige os dois.
- Chave, senhas e tokens são ocultados no Module Log.
- Todas as automações nascem desligadas.
- Variação de preço acima de 50% nunca é gravada pelo cron.
- Quem manda renovar é o WHMCS, depois do pagamento. Em e-mail e Reseller Hosting, a renovação automática da ResellerClub é criada desligada.
- No Cloud Hosting a API não documenta como desligar a renovação automática. Com ela ligada, a ResellerClub renovaria sozinha e a fatura paga compraria outro período. Por isso o addon não contrata nem renova Cloud Hosting até você desligá-la no painel e marcar **Cloud Hosting sem renovação automática** na configuração. O addon não consegue conferir essa opção: revise-a a cada contratação nova.
- Cliente excluído no WHMCS: o addon só anota no momento da exclusão. O cron diário confirma que o cliente saiu do WHMCS e então remove o vínculo e, se **Excluir clientes** estava ligado na exclusão e continua ligado, a conta na ResellerClub. Desligada a opção nesse intervalo, o vínculo fica para você decidir na aba **Clientes**, mesmo que a opção seja religada. Salvar a configuração de qualquer addon do WHMCS também leva as exclusões ainda não feitas para essa decisão, porque o WHMCS não informa o que foi alterado. O cron tenta cada exclusão uma vez; se falhar, ela também fica para você decidir.
- Contratação, renovação, contas, adicionais e exclusão são registradas antes do envio. Sem confirmação da ResellerClub, o serviço fica bloqueado até você resolver a pendência na aba **Serviços**. Isso evita comprar duas vezes. Todo erro HTTP 5xx conta como sem confirmação, mesmo com uma mensagem de recusa legível: a API não diz se o servidor chegou a executar. Uma recusa comum pode, então, exigir que você marque "não aconteceu" antes de repetir.
- Só valem as faturas do dono atual do serviço. Depois de transferir um serviço com renovação paga e ainda não executada, renove pelo painel da ResellerClub.
- O período e o uso são controlados por item de fatura (`tblinvoiceitems.id`). Dividir ou juntar faturas não muda o que cada item renova; dois itens pagos valem duas renovações.
- Mudar o domínio do serviço no WHMCS bloqueia as operações até o domínio voltar ou o vínculo ser refeito: o pedido continua sendo do domínio anterior.
- O Renew exige que plano, contas e adicionais do WHMCS já estejam aplicados no pedido. Se uma mudança de contas ou adicionais falhou, repita o Change Package antes. Trocar o serviço para um produto de outra família bloqueia todas as operações.
- A contratação usa a cobrança paga mais antiga do serviço, com o período dela. Se há mais de uma em aberto e nenhuma paga, se o período da cobrança não foi registrado, se o produto usa cobrança proporcional (Prorata Billing) ou se a cobrança escolhida foi emitida com ela, a contratação é recusada. Uma cobrança proporcional cancelada não impede contratar com uma nova, integral.
- Cada serviço corresponde a um pedido, com quantidade 1. Serviço com quantidade maior não contrata, não renova, não altera e não vincula: deixe **Allow Multiple Quantities** desligado nos produtos do addon. Serviço suspenso não contrata.
- Cada fatura paga vale uma renovação. O botão Renew sem fatura paga pendente é recusado; nesse caso, renove pelo painel da ResellerClub.
- A renovação compra o período cobrado na fatura, registrado quando ela nasce, e não o ciclo atual do serviço. Fatura sem período registrado não renova.
- O plano de cada pedido fica no vínculo. O addon não troca plano: o Change Package é recusado antes de qualquer compra. Troque pelo painel da ResellerClub e refaça o vínculo. Para o cliente não pagar por um upgrade que o módulo recusa, não ofereça upgrade entre planos de hospedagem no WHMCS.
- Os vínculos pertencem a uma revenda e a um ambiente (produção ou teste). Se o registrador passar a usar outra, o addon para; veja [Troca de revenda](#troca-de-revenda).
- Contratação ou encerramento sem confirmação é conferido na ResellerClub por cerca de 10 segundos. A contratação só é concluída se a resposta trouxer o número do pedido (`entityid`) e esse pedido for da família, do domínio e do cliente certos, estiver ativo, sem vínculo e fora da lista lida logo antes do envio; o encerramento, só se o pedido estiver `Deleted`. Fora disso, a operação fica pendente; sem o `entityid`, o addon não procura candidatos, porque um pedido novo do domínio pode ter sido feito por fora. A compra nunca é reenviada.
- Se o vencimento já avançou na ResellerClub, a próxima tentativa encerra a pendência sem comprar de novo.
- O acesso único existe só nos serviços de hospedagem. Ele abre a conta inteira do cliente na ResellerClub e só funciona com o serviço **Active** no WHMCS e para o titular do cliente. Usuário convidado é recusado, mesmo com a permissão de acesso único (`productsso`), e vê só um aviso de falha; o motivo fica no Activity Log. O botão fica só na página do serviço, na área do cliente, e não depende de servidor associado.
- Nos serviços de e-mail, o titular gerencia as contas na própria página do serviço: caixas, senhas, suspensão, exclusão e encaminhamentos. O painel da ResellerClub não abre, nem por envio manual do formulário. Usuário convidado não vê a lista nem executa ações.
- Criar caixa usa só as vagas contratadas. Sem vaga, o cliente é orientado a contratar mais pelo WHMCS; essa tela nunca compra na API. Conta só de encaminhamento não ocupa vaga.
- A senha redefinida aparece uma única vez, na resposta do envio, sem cache. Senhas não vão para log, sessão, banco nem endereço. O Activity Log registra quem fez cada ação e em qual conta.
- Cada formulário das contas vale para um envio: recarregar a página não repete a ação. Se a ResellerClub não confirmar, o cliente é avisado para conferir a lista antes de tentar de novo.
- Cada serviço guarda o número do pedido e o cliente dono. Se o serviço mudar de cliente no WHMCS, o acesso ao painel e as operações param até você reconciliar o dono.
- Antes de cada operação e de mostrar dados do pedido, o addon confere na ResellerClub se ele ainda está na conta do cliente. Se saiu, ou se a consulta falhar, a operação para.
- Os parâmetros recebidos do WHMCS são comparados com o cadastro atual do serviço. Se o cliente, o produto, o domínio ou as opções mudaram nesse meio-tempo, nada é enviado.
- Se o plano do produto mudou depois de uma contratação sem confirmação, a tela pede qual plano o pedido tem na ResellerClub antes de vincular.
- Pedido que pode ser de uma contratação sem confirmação só pode ser vinculado ao serviço dessa contratação.
- Repetir uma contratação já concluída devolve sucesso sem comprar de novo, enquanto o serviço estiver pendente no WHMCS.
- A senha do cliente no WHMCS nunca é enviada à ResellerClub. A conta criada pelo addon recebe uma senha aleatória, e o cliente usa a página do serviço.
- Preço recebido que não seja um número positivo é tratado como ausente: o período não é gravado. Nos produtos, o período só vale com preço de contratação e de renovação, em todas as faixas de contas. Preço que vire zero na conversão para outra moeda interrompe a sincronização.
- Transferência com outro cadastro em aberto do mesmo domínio no WHMCS não é ativada sozinha: os dois seriam cobrados. Cancele o repetido.
- Domínio ativo em mais de um cliente do WHMCS não é movido nem recebe serviço até sobrar um só cadastro ativo.
- Cobrança proporcional não pode ser vinculada como "a renovar": ela travaria as renovações seguintes. Renove esse período pelo painel.
- Serviço suspenso no WHMCS não é vinculado a pedido ativo na ResellerClub, nem o contrário. Alinhe a situação antes.
- Clientes são ligados por ID. E-mail igual só sugere o par: você confirma na aba **Clientes**, porque o vínculo dá acesso ao painel da conta.
- Mover um domínio leva junto os outros produtos dele. A tela lista o que encontrou e pede confirmação. Se alguma família não puder ser consultada, a mudança é recusada. Contratação e movimentação do mesmo domínio não rodam juntas, e um domínio que ainda precisa ir para a conta do dono dele no WHMCS não recebe serviço novo, seja quem for o contratante. O mesmo vale para domínio ativo no WHMCS com o registrador ResellerClub que não esteja na sua revenda: corrija a ficha dele antes.
- Cada linha marcada na tela leva um resumo do que foi exibido. Se os dados mudarem antes do envio, a linha é recusada.
- Uma operação por vez em cada serviço e uma ação administrativa por vez, com trava no banco (`GET_LOCK`). Quem chega durante outra execução espera até 15 segundos e depois recebe um aviso, sem nada enviado. O cron espera até 5 minutos.
- Antes de gravar um preço, o addon relê o valor atual. Se alguém o mudou depois da comparação, ou se a cotação, a moeda de venda ou a configuração do produto mudou, a gravação é recusada. Os preços de TLD em todas as moedas seguem a cotação do WHMCS: valor ajustado à mão em moeda secundária aparece como diferença e é regravado. Nos TLDs a gravação passa pela API do WHMCS, então resta um intervalo mínimo entre a leitura e a gravação.
- Uma transferência só é ativada sozinha se o domínio entrou na ResellerClub depois da data do pedido no WHMCS. Domínio sem pedido fica para ativação manual. O reenvio de autorização segue a mesma regra e exige que o domínio esteja na conta do cliente.
- A resposta das chamadas de clientes (`customers/...`), que traz cadastro, PIN de suporte ou token, a do detalhe de pedido (`.../details.json`), que pode trazer a senha da hospedagem, e a de toda chamada que envia senha ficam fora do Module Log; só o código HTTP é registrado.
- Quando uma chamada que envia senha falha, a mensagem da ResellerClub é omitida em todo lugar: aparece só o código HTTP. Isso vale também para o cadastro de clientes.

## Instalação

Requisitos: PHP 8.1 ou superior e registrador ResellerClub ativo no WHMCS, com chave válida.

O zip não fica no repositório. Gere-o a partir da tag, já com o que vai para o servidor:

```bash
git archive --format=zip -o seixastecrc-1.3.1.zip v1.3.1 modules README.md
```

```bash
# No servidor do WHMCS. Ajuste os três valores.
WHMCS=/home/USUARIO/public_html/billing
BANCO=NOME_DO_BANCO
PACOTE=/root/seixastecrc-1.3.1.zip

set -euo pipefail
php -v | head -1

# 1. Backup do banco (pede a senha) e conferência
umask 077
mysqldump --single-transaction -u USUARIO_DO_BANCO -p "$BANCO" > ~/whmcs-antes-seixastecrc.sql
tail -1 ~/whmcs-antes-seixastecrc.sql   # deve mostrar "Dump completed"

# 2. Não sobrescrever nada
test ! -e "$WHMCS/modules/addons/seixastecrc"
test ! -e "$WHMCS/modules/servers/seixastecrc"

# 3. Copiar e ajustar o dono
unzip -q "$PACOTE" 'modules/*' -d "$WHMCS"
chown -R --reference="$WHMCS/configuration.php" "$WHMCS"/modules/{addons,servers}/seixastecrc
```

Depois, no WHMCS: Configuration > System Settings > Addon Modules, ative **SeixasTec ResellerClub** e dê acesso ao seu grupo de administradores.

- TLD criado pelo addon nasce só com 1 ano (2 no `.ai`, o único que ele aceita, e sem transferência se a tabela não tiver preço de transferência para 2 anos) e sem proteção de identidade, porque os limites variam por TLD e a API não os informa. O `.au`, por exemplo, vai até 5 anos e não aceita a proteção. Ligue o resto no WHMCS depois de conferir; a partir daí o addon mantém os preços dos períodos vendidos.
- O preço de domínio de cada período é o valor por ano daquele período vezes o número de anos, como a [ResellerClub documenta](https://manage.resellerclub.com/kb/servlet/KBServlet/faq907.html). Período vendido no WHMCS e sem preço na ResellerClub fica como está e aparece como aviso. Se a gravação mudaria esse período em outra moeda, o cron retém o TLD. A promoção vale só para o registro de 1 ano e não é gravada depois de vencer. A que já foi gravada continua no WHMCS até a sincronização seguinte: com **Aplicar promoções de TLD**, ligue também **Cron: preços de TLD**.
- Domínio só é importado se o WHMCS tiver preço de renovação de 1 ano para o TLD dele (2 anos no `.ai`).
- Contratação sem fatura só acontece em serviço que nunca foi cobrado, e nunca se o domínio já tiver pedido da mesma família na ResellerClub: nesse caso, vincule o pedido.

## Atualização

Para quem já tem o addon instalado. Não desative o addon: a troca é só de arquivos, e da 1.2.0 ou da 1.3.0 para a 1.3.1 não há mudança no banco. Gere o zip como na instalação.

`GUARDA` precisa ficar no mesmo sistema de arquivos do WHMCS e fora da pasta pública do site. As duas versões são preparadas e conferidas ali; se algo falhar até esse ponto, o site não foi tocado. A troca só move pastas.

```bash
# No servidor do WHMCS, como root e na mesma sessão. Ajuste os três valores.
WHMCS=/home/USUARIO/public_html/billing
GUARDA=/home/USUARIO
PACOTE=/root/seixastecrc-1.3.1.zip
TROCA="$GUARDA/seixastecrc-troca-$(date +%Y%m%d-%H%M%S)"
echo "Pasta desta troca: $TROCA"

(
set -euo pipefail
umask 022

# 1. Conferir o lugar
case "$(realpath "$GUARDA")/" in */public_html/*|"$(realpath "$WHMCS")"/*) echo "GUARDA está dentro do site"; exit 1;; esac
for parte in addons servers; do
    test -d "$WHMCS/modules/$parte/seixastecrc"
    test "$(stat -c %d "$GUARDA")" = "$(stat -c %d "$WHMCS/modules/$parte/seixastecrc")"
done
mkdir -m 700 "$TROCA"

# 2. Preparar e conferir a versão nova
unzip -tq "$PACOTE"
unzip -q "$PACOTE" 'modules/*' -d "$TROCA/nova"
test -f "$TROCA/nova/modules/servers/seixastecrc/seixastecrc.php"
grep "'version' => '1.3.1'" "$TROCA/nova/modules/addons/seixastecrc/seixastecrc.php" # a versão do pacote
chown -R --reference="$WHMCS/configuration.php" "$TROCA/nova/modules"

# 3. Copiar e conferir a versão atual
for parte in addons servers; do
    mkdir -p "$TROCA/anterior/$parte" "$TROCA/retirada/$parte"
    cp -a "$WHMCS/modules/$parte/seixastecrc" "$TROCA/anterior/$parte/"
    diff -r "$WHMCS/modules/$parte/seixastecrc" "$TROCA/anterior/$parte/seixastecrc"
done
(cd "$TROCA/anterior" && find . -type f -exec sha256sum {} +) > "$TROCA/anterior.sha256"

# 4. Trocar, só com mv
for parte in addons servers; do
    mv -T "$WHMCS/modules/$parte/seixastecrc" "$TROCA/retirada/$parte/seixastecrc"
    mv -T "$TROCA/nova/modules/$parte/seixastecrc" "$WHMCS/modules/$parte/seixastecrc"
done
echo "Atualização concluída"
)
```

Sem a linha "Atualização concluída", a troca pode ter parado no meio: volte à versão anterior com os comandos abaixo. Eles servem também para desfazer uma atualização completa, podem ser repetidos e funcionam se faltar uma das pastas no site. A versão anterior é conferida antes de qualquer mudança, e nada é apagado.

```bash
# Use a pasta mostrada no início da atualização.
WHMCS=/home/USUARIO/public_html/billing
TROCA=/home/USUARIO/seixastecrc-troca-AAAAMMDD-HHMMSS

(
set -euo pipefail

# 1. Conferir a versão anterior e preparar uma cópia dela
(cd "$TROCA/anterior" && sha256sum --quiet -c ../anterior.sha256)
VOLTA=$(mktemp -d "$TROCA/volta-XXXXXX")
mkdir "$VOLTA/retirada"
cp -a "$TROCA/anterior" "$VOLTA/pronta"
diff -r "$TROCA/anterior" "$VOLTA/pronta"
test -d "$VOLTA/pronta/addons/seixastecrc"
test -d "$VOLTA/pronta/servers/seixastecrc"

# 2. Trocar, só com mv
for parte in addons servers; do
    if test -e "$WHMCS/modules/$parte/seixastecrc"; then
        mv -T "$WHMCS/modules/$parte/seixastecrc" "$VOLTA/retirada/$parte"
    fi
    mv -T "$VOLTA/pronta/$parte/seixastecrc" "$WHMCS/modules/$parte/seixastecrc"
done
echo "Versão anterior de volta"
)
```

Depois de validar a versão nova, a pasta da troca pode ser apagada.

## Validação

1. Aba **Início**: precisa mostrar a conexão. Depois ligue **Consultar saldo** e compare com o painel. A documentação só descreve essa consulta para sub-revendas: se der erro ou outro valor, desligue.
2. Abas **Clientes**, **Domínios** e **Serviços**: compare com o painel. Abrir as abas não grava nada.
3. Aba **Preços de TLD**: confira um `.com` com o painel antes de aplicar.
4. Campo **Preço de produto na API**: a documentação não diz se o valor é mensal ou total. Abra a aba Produtos (ela consulta os preços e para, pedindo a escolha) e compare um plano de 12 meses do painel com o valor de `products/customer-price.json` no Module Log. Até você escolher, os preços de produto ficam bloqueados.
5. Aba **Produtos**: crie um plano. Ele nasce oculto; revise preço e nome antes de publicar.
6. Contas de e-mail, como titular, em um serviço de e-mail ativo: crie um encaminhamento temporário (não ocupa vaga), adicione e remova um destino, suspenda, reative e exclua. Se houver vaga, crie também uma caixa temporária, troque e redefina a senha, entre no webmail e exclua a caixa. Compare cada passo com o painel e confira se o Module Log e o Activity Log não mostram senha.
7. Faça a primeira contratação com um pedido de baixo valor. Ela gera cobrança real no saldo da ResellerClub.

> [!danger] Um módulo por função
> Antes de ligar uma automação aqui, desligue a equivalente no RC & LB Tools ou no RCM Core Console. Com as duas ligadas, clientes e preços são gravados em dobro.

## Migrar os serviços atuais

1. Crie o produto equivalente na aba **Produtos**, ou troque o módulo do produto existente para **SeixasTec ResellerClub** e preencha Produto, ID do plano e Contas incluídas.
2. Na aba **Clientes**, confirme os pares com o mesmo e-mail depois de conferir o cadastro.
3. Nos e-mails, ajuste as contas adicionais do serviço para que incluídas + adicionais sejam iguais às contas do pedido.
4. Na aba **Serviços**, vincule cada pedido ao serviço existente. Nos e-mails, informe quantas contas o pedido tem hoje; no Cloud Hosting, os adicionais de CPU e RAM. Se o pedido tem adicional, o serviço precisa cobrar pela opção `cpu` ou `ram`; senão o vínculo é recusado. O contrário também: serviço que cobra um adicional que o pedido não tem é recusado. Confira no painel se o plano é o mesmo do produto.
   Se o serviço tem faturas pagas, em aberto ou em rascunho, fora a de uma contratação sem confirmação, informe quantas das mais novas ainda não foram renovadas na ResellerClub. A fatura da contratação não conta: se só ela existe, informe 0. O mesmo campo aparece ao retomar uma importação. Elas ficam disponíveis para renovar pelo ciclo atual do serviço; as demais são dadas como usadas.
5. Confira a situação e a validade na ficha do serviço.
6. Só então desative o módulo antigo.

## Troca de revenda

Trocar só a API Key não exige nada. Se o Reseller ID ou o modo de teste mudar, os IDs gravados deixam de valer. Faça um backup das tabelas `mod_seixastecrc_*` e, com o addon desativado, apague os vínculos para refazê-los na revenda nova:

```sql
DELETE FROM mod_seixastecrc_pedidos;
DELETE FROM mod_seixastecrc_clientes;
DELETE FROM mod_seixastecrc_importacoes;
DELETE FROM mod_seixastecrc_movimentos;
```

Mantenha `mod_seixastecrc_faturas`: ela impede que uma fatura já usada renove de novo.

## Reversão

```bash
# 1. No WHMCS, desative o addon. Isso para ganchos e cron.
# 2. Se algum produto já usa o módulo novo, volte o módulo dele para o anterior.
# 3. Remova os arquivos:
rm -r "$WHMCS/modules/addons/seixastecrc" "$WHMCS/modules/servers/seixastecrc"
```

- A desativação mantém as cinco tabelas. Para apagar os vínculos: `DROP TABLE mod_seixastecrc_pedidos, mod_seixastecrc_faturas, mod_seixastecrc_clientes, mod_seixastecrc_importacoes, mod_seixastecrc_movimentos;`
- Para desfazer preços, extraia do backup só `tblpricing` e `tbldomainpricing` e restaure em banco separado antes de copiar. Restaurar o banco inteiro apaga faturas e pedidos criados depois do backup.
- O que foi executado na ResellerClub (contratação, renovação, exclusão, mudança de dono) não volta com esta reversão.

## Opções configuráveis

| Nome da opção | Tipo | Efeito |
| --- | --- | --- |
| `contas\|Contas adicionais` | Quantidade | Soma às contas incluídas (e-mail). Criada pela aba Produtos |
| `cpu\|CPU adicional` | Sim/Não | Adiciona `cpu_1` ao Cloud Hosting. Crie com o seu preço |
| `ram\|RAM adicional` | Sim/Não | Adiciona `ram_1` ao Cloud Hosting. Crie com o seu preço |

CPU e RAM precisam ser do tipo Sim/Não. Serviço que cobra mais de uma unidade é recusado, porque o addon contrata só uma.

## Pendências

| Tela | Quando aparece | O que fazer |
| --- | --- | --- |
| Operações sem confirmação | A resposta da ResellerClub se perdeu ou veio pendente | Conferir no painel e marcar se aconteceu ou não |
| Contratação sem confirmação, com o pedido criado | A resposta da contratação se perdeu | Vincular o pedido ao serviço na lista de pedidos sem serviço. No Cloud Hosting, informar só os adicionais que o pedido já tem e repetir a criação no WHMCS, que compra os que faltam |
| Contratação sem confirmação, com o pedido em outra conta | O pedido ou o serviço mudou de cliente depois da contratação | Deixar o serviço no WHMCS e o pedido na ResellerClub com o mesmo cliente e vincular o pedido a esse serviço. Enquanto isso, ele não é oferecido a outro serviço |
| Contratação sem confirmação, com o serviço excluído do WHMCS | O serviço foi apagado antes de resolver a pendência | Conferir no painel e usar "Aconteceu na ResellerClub": a reserva sai e o pedido volta à lista para outro destino |
| Importações incompletas | O WHMCS falhou no meio de uma importação | Corrigir a causa e usar **Retomar**. Ajuste de situação, datas ou quantidades feito no WHMCS nesse intervalo interrompe a retomada em vez de ser sobrescrito. O valor recorrente é sempre recalculado pelo preço cadastrado: ajuste-o depois de concluir. Enquanto houver importação aberta, o pedido não pode ser vinculado a outro serviço. Pedido cancelado ou marcado como fraude no WHMCS não é retomado. O descarte só é aceito depois de cancelar ou excluir o item incompleto |
| Movimentações enviadas | A ResellerClub aceitou mover o domínio, mas o addon ainda não o viu na conta de destino. Até lá, o domínio não recebe serviço novo | Nada, se terminou: o registro sai na próxima contratação ou movimentação. Se falhou, conferir no painel e encerrar |
| Clientes excluídos do WHMCS e ainda vinculados | O cron diário ainda não rodou, ou a ResellerClub não confirmou | Aguardar o cron, repetir a exclusão ou remover só o vínculo local |
| Serviços que mudaram de cliente | O serviço foi transferido no WHMCS | Mover o pedido na ResellerClub e reconciliar |

O cron diário avisa por e-mail enquanto houver operação ou importação pendente.

## Testes

```bash
composer install
php tests/run.php
```

## Não verificado

- Renovação e mudança de contas ou adicionais na API real.
- Formato das respostas de `add.json` e `delete.json`. Na API real, as duas operações foram feitas, mas o addon não reconheceu a resposta como `Success` nem `true`. O Activity Log mostra só o código HTTP e os nomes dos campos recebidos.
- A conferência automática de contratação e encerramento, na API real. A [documentação](https://manage.resellerclub.com/kb/answer/2949) lista `entityid` na resposta de `add.json`, mas não se sabe se ele vem enquanto a ação está em execução; se não vier, a contratação fica pendente para vínculo manual.
- A recusa do painel e das contas de e-mail a um usuário convidado, em um WHMCS real.
- Contas de e-mail: criar caixa com sucesso (sem o SPF no DNS a ResellerClub recusa, e o cliente é orientado), redefinir senha e trocar senha na API real. A documentação não informa a unidade do espaço (tratada como KB), o nome do campo da senha redefinida (são aceitos só `newPassword`, `newPasswd`, `password` e `passwd`; se vier outro, o Activity Log mostra os nomes recebidos), a resposta da busca em um pedido sem contas (presumida igual à da página além do fim, vista na API real), as regras de senha nem se a caixa guarda cópia do que encaminha.
- Situações que a ResellerClub devolve em cada operação. Só `Success` ou `true` contam como concluído. Contratação e encerramento também são conferidos na pesquisa; o resto vira pendência para você conferir.
- Se o WHMCS mantém o ID do item ao dividir e juntar faturas. A documentação diz que os itens são movidos, sem citar o ID. Teste com duas faturas antes de usar essas funções; se o ID mudar, o Renew pode ser recusado ou repetir uma cobrança já usada.
- Se a consulta de saldo aceita a própria revenda.
- Se `<familia>/search.json` filtra por `domain-name` e já mostra um pedido recém-criado. Disso dependem a recusa de contratar em domínio que já tem pedido da família e a de liberar uma pendência com pedido criado.
- Momento em que o WHMCS marca a fatura como paga em relação à renovação do módulo. Se a renovação vier antes, ela é recusada com aviso, sem compra.
- Ordem em que o WHMCS grava os itens e chama o gancho `InvoiceCreation`. Se o período não for registrado, a renovação é recusada com aviso, sem compra.
- Filtro `order-id` da pesquisa de cada família, usado para conferir o dono. Se não devolver o pedido, a operação é recusada.
- Campo `orders.creationdt` da pesquisa de domínios. Sem ele, nenhuma transferência é ativada sozinha.
- Resposta de `actions/search-current.json` quando não há ação. Se vier como erro, a transferência não é ativada sozinha.
- `GET_LOCK` no banco do servidor. Existe em MySQL e MariaDB; em cluster com mais de um nó de escrita, a trava vale só no nó que a recebeu.
- Nome e obrigatoriedade das colunas das opções configuráveis e do modelo de e-mail no WHMCS 9.1.2. Elas não fazem parte da API documentada.
- Formato de `products/plan-details.json` e `products/category-keys-mapping.json`. Se vier diferente, a aba mostra lista vazia ou "plano N", sem gravar nada.
- Preços do Enterprise Email usam o mesmo formato do Business Email, por suposição.

## Fontes

- [HTTP API da ResellerClub](https://manage.resellerclub.com/kb/answer/744)
- [Módulos de provisionamento do WHMCS](https://developers.whmcs.com/provisioning-modules/)
- [Módulos addon do WHMCS](https://developers.whmcs.com/addon-modules/)
