---
title: Revisão do addon SeixasTec ResellerClub
date: 2026-12-29
versao_revisada: 1.0.0
revisor: codex-cli 0.180.0, gpt-6.3-astra, esforço medium
versao_final: 1.1.0
status: 1.0.0 não deve ser instalada; 1.1.0 aprovada sem recomendações
tags: [whmcs, resellerclub, revisao]
---
# Revisão do addon SeixasTec ResellerClub

## Situação da versão 1.1.0

| Etapa | Revisor | Resultado |
| --- | --- | --- |
| Rodadas 1 a 35 | Codex, gpt-6.3-astra, medium | Recomendações em todas; todas corrigidas |
| Rodada 36 | Codex, gpt-6.3-astra, medium | Bloqueada pelo filtro de cibersegurança da OpenAI, sem relatório |
| Segurança à parte | Claude, leitura do código | 2 ajustes: acesso único só com serviço ativo; detalhe do pedido fora do Module Log |
| Rodada 37 | agy 1.6.4, gemini-4-neon-medium | SEM RECOMENDAÇÕES |

- Verificações automáticas: 681 passando, com API simulada.
- O Codex deixou a segurança de fora em algumas rodadas. O Gemini não detalhou o que examinou nem abriu `tests/run.php`.
- Antes do bloqueio da rodada 36, o Codex citou "divergências entre a validação do vínculo e a execução das operações", sem detalhar. Reli esse trecho em `Pedidos.php` e não achei falha concreta.
- Não testado: API real, WHMCS real e disputa de travas no MySQL.

## Revisão da versão 1.0.0

Os achados abaixo foram corrigidos na 1.1.0.

O Codex apontou 17 achados e 5 suspeitas. Conferi os 17: **todos procedem**. Nove foram reproduzidos com a API simulada; oito, por leitura do código.

### P0: bloqueia a instalação

| ID | Falha | Conferência | Correção |
| --- | --- | --- | --- |
| C01 | Repetir uma renovação após perda de resposta envia outra cobrança | Reproduzido: 2 chamadas, 2 envios | Registrar cada renovação por período e bloquear até conferir o vencimento remoto |
| C02 | Serviço passado do cliente A para o B no WHMCS abre o painel de A para B | Reproduzido: o token continua sendo de A | Guardar o dono no vínculo e recusar acesso e operações se ele mudou |
| C03 | HTTP 502 a 504 com JSON libera nova tentativa de compra | Reproduzido com 504 | Só tratar como recusa o erro explícito da ResellerClub |
| A01 | Respostas `false`, nula ou truncada viram sucesso | Reproduzido. "Pending" também passa, mas pode ser só um pedido aceito | Validar a resposta de cada operação |
| A02 | Encerramento recusado (`false`) apaga o vínculo | Reproduzido | Só remover o vínculo após confirmação |
| A06 | Repetir aumento de contas após perda de resposta compra de novo. Vale também para CPU e RAM | Reproduzido com contas: 2 envios | Registrar a alteração antes do envio e bloquear repetição |

### P1: antes de migrar serviços

| ID | Falha | Conferência | Correção |
| --- | --- | --- | --- |
| A03 | Vincular um segundo pedido do mesmo domínio substitui o primeiro | Reproduzido: pedido de cloud substituiu o de e-mail | Excluir serviços já vinculados e exigir a mesma família |
| A04 | "Mover domínio" usa um método que move os produtos do domínio | Leitura do código e da documentação | Listar tudo o que será movido antes de confirmar |
| A05 | A conta do cliente é achada só pelo e-mail | Leitura | Guardar a correspondência entre os IDs |
| A07 | Importar e-mail com 20 contas mantém o preço de uma conta no WHMCS | Reproduzido: a quantidade não vai para o pedido | Preencher a opção de contas e recalcular |
| M02 | Itens suspensos entram como ativos | Leitura | Preservar a situação original |
| M03 | Compra incerta que não aconteceu deixa o serviço travado sem opção na tela | Leitura | Criar ação para liberar após conferência |
| M04 | Falha no fim da importação pode deixar serviço sem vínculo | Leitura | Reservar o pedido antes e permitir retomada |

### P2: antes de ligar o cron

| ID | Falha | Conferência | Correção |
| --- | --- | --- | --- |
| A08 | Transferência é ativada sem conferir o dono na ResellerClub | Leitura | Comparar o cliente e o pedido |
| M01 | Se a ResellerClub repetir a chave ou uma senha em um erro, ela aparece no log e no e-mail do cron | Reproduzido com chave fictícia | Ocultar segredos também nas mensagens de erro |
| M05 | Opção de contas compartilhada entre produtos pode receber o preço do último | Leitura | Recusar grupos compartilhados com preços diferentes |
| M06 | O limite de 50% nos TLDs só compara a moeda configurada | Leitura | Comparar todas as moedas |

### Suspeitas: só o ambiente real responde

- Preço mensal ou total por família de produto.
- Renovação automática padrão do Cloud Hosting na ResellerClub.
- Plano de Cloud Hosting oferecido na região errada quando a API não separa EUA e Índia.
- Colunas internas do WHMCS 9.1.2 para opções configuráveis e modelos de e-mail.
- Nomes dos campos do registrador (`ResellerID`, `APIKey`, `TestMode`).

### O que passou

O Codex não confirmou falhas de CSRF, XSS ou injeção de SQL. O teste existente passou inteiro, mas não cobria os casos acima.
