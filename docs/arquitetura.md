---
title: Arquitetura do addon SeixasTec ResellerClub
date: 2026-12-29
versao: 1.3.0
tags: [whmcs, resellerclub, arquitetura]
---
# Arquitetura

## Visão geral

```mermaid
flowchart LR
    ADM[Equipe] --> ADD[Addon: abas e ganchos]
    CLI[Cliente] --> SRV[Módulo de provisionamento]
    CRON[Cron diário] --> ADD
    ADD --> LIB[lib: regras de negócio]
    SRV --> LIB
    LIB --> DB[(Tabelas mod_seixastecrc_*)]
    LIB --> W[API local e tabelas do WHMCS]
    LIB --> RC[HTTP API da ResellerClub]
    REG[Registrador resellerclub do WHMCS] -. credenciais .-> LIB
```

O addon não guarda credenciais. Ele lê Reseller ID, API Key e modo de teste do registrador `resellerclub` do WHMCS a cada uso.

## Componentes

| Arquivo | Responsabilidade |
| --- | --- |
| `modules/addons/seixastecrc/seixastecrc.php` | Configuração, criação das tabelas, abas e ações da equipe |
| `modules/addons/seixastecrc/hooks.php` | Ganchos do WHMCS, cron e widget de saldo |
| `modules/servers/seixastecrc/seixastecrc.php` | Criar, renovar, suspender, reativar, encerrar, alterar, trocar senha, acesso único da hospedagem e contas de e-mail |
| `lib/Api.php` | Chamadas HTTP, paginação, interpretação das respostas e ocultação de segredos |
| `lib/Rc.php` | Famílias de produto, ciclos, configuração, API local e trava |
| `lib/Clientes.php` | Vínculo, criação, atualização e exclusão de clientes |
| `lib/Dominios.php` | Importação, dono, movimentação, RAA e transferências |
| `lib/Precos.php` | Preços de TLD e de produto, criação de produtos |
| `lib/Pedidos.php` | Contratação, renovação, vínculo e pendências de serviço |
| `lib/Contas.php` | Contas de e-mail do pedido: lista, senhas, suspensão, exclusão e encaminhamentos |
| `lib/Importacoes.php` | Importação em etapas, com retomada e descarte |
| `lib/Rotinas.php` | Saldo e tarefas do cron diário |

`lib/` fica em `modules/addons/seixastecrc/`. O módulo de provisionamento depende dela: instale as duas partes juntas.

## Tabelas

| Tabela | Chave | Guarda |
| --- | --- | --- |
| `mod_seixastecrc_pedidos` | Serviço do WHMCS | Pedido, cliente dono, conta, plano, contas, adicionais e operação pendente |
| `mod_seixastecrc_faturas` | Item de fatura | Período cobrado e se já foi usado |
| `mod_seixastecrc_clientes` | Cliente do WHMCS | Conta na ResellerClub e exclusão anotada |
| `mod_seixastecrc_importacoes` | Pedido ou domínio | Etapa e dados de uma importação aberta |
| `mod_seixastecrc_movimentos` | Domínio | Movimentação de conta ainda não confirmada |

A desativação não apaga nenhuma delas.

## Ganchos

| Gancho | Efeito |
| --- | --- |
| `ClientAdd`, `ClientEdit` | Cria e atualiza a conta, se **Sincronizar clientes** estiver ligado |
| `PreDeleteClient` | Só anota a exclusão; o cron decide |
| `AddonModuleConfigSave` | Leva as exclusões ainda não feitas para decisão manual |
| `InvoiceCreation`, `InvoiceCreated` | Registra o período cobrado em cada item |
| `DailyCronJob` | Pendências, exclusões, saldo, RAA, transferências e preços |
| `AdminHomeWidgets` | Mostra o saldo |
| `ClientAreaPrimarySidebar` | Tira **Alterar senha** do menu dos serviços de e-mail |

## Como uma compra é protegida

```mermaid
sequenceDiagram
    participant W as WHMCS
    participant A as Addon
    participant R as ResellerClub
    W->>A: criar ou renovar
    A->>A: trava do serviço
    A->>R: confere dono e domínio do pedido
    A->>A: confere cadastro e fatura, grava a operação
    A->>R: envia a compra
    alt sucesso explícito
        A->>A: conclui e consome a fatura
    else recusa explícita
        A->>A: libera a operação
    else sem resposta, 5xx ou resposta incerta
        A->>R: na contratação com entityid na resposta, consulta esse pedido até três vezes
        A->>A: conclui se ele for o da compra e estiver ativo; senão, mantém a pendência e bloqueia repetição
    end
```

Só `Success` ou `true` contam como sucesso. Uma pendência só sai por conferência na aba **Serviços**, na renovação quando o vencimento já avançou na ResellerClub, ou logo após o envio, se a consulta ao pedido provar a contratação ou o encerramento. Um pedido novo do domínio não prova a contratação: ele pode ter sido feito por fora.

## Regras para quem alterar o código

- Toda operação que custa dinheiro grava a pendência antes do envio.
- `ApiException` com código 0 significa resultado incerto: nunca trate como recusa.
- Depois de cada consulta remota, confira de novo o cadastro local. Ele pode ter mudado durante a espera.
- Ligue cliente e conta por ID. E-mail igual não prova que é a mesma pessoa.
- Ação da equipe usa a lista refeita no servidor e a marca da linha exibida, com `check_token`.
- Resposta que pode trazer senha, PIN ou token não vai para o Module Log.
- Só o titular do cliente (`is_owner` em `GetUserPermissions`) abre o painel, conferido antes de pedir o token. O token abre a conta inteira na ResellerClub e não passa por HTML, log nem mensagem de erro. Serviço de e-mail não abre o painel.
- Ação do cliente nas contas de e-mail segue esta ordem: POST, `check_token`, titular, chave de uso único, trava do serviço, vínculo e situação, conta na lista do pedido, nova conferência local e envio. O pedido vem do vínculo, nunca do formulário.
- Só o texto de `Aviso` chega ao cliente. O das outras exceções fica no Activity Log.
- A leitura das contas só termina na resposta que a API real dá além da última página: `SUCCESS`, `users` vazio e a mensagem exata `No Records found`. Qualquer outro vazio torna a lista indisponível. Não conclua o fim pelo tamanho da página: ele não está confirmado.
- O formato `{"response":{...}}` só é aberto nas rotas `mail/`, e uma situação de fora que não seja sucesso prevalece.
- Encaminhamentos usam os métodos de administrador (`add-admin-forwards`, `delete-admin-forwards`): a documentação marca os de usuário como em descontinuação.
- Mudança de comportamento exige um teste em `tests/run.php`.

## Testes

`php tests/run.php` usa SQLite em memória e simula as duas APIs. Ele não cobre travas do MySQL, telas reais do WHMCS nem respostas reais da ResellerClub.
