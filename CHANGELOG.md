---
title: Histórico do addon SeixasTec ResellerClub
tags: [whmcs, resellerclub, changelog]
---
# Histórico

## 1.3.1 (2026-12-31)

### Alterado

- As 6 abas administrativas do addon (`Início`, `Clientes`, `Domínios`, `Preços de TLD`, `Produtos` e `Serviços`) passaram a usar a mesma identidade visual da área do cliente, com CSS restrito a `.rca-wrap`, tabelas densas com rolagem horizontal própria e destaque visual para ações de impacto financeiro, confirmação ou exclusão. Regras, campos, confirmações e textos foram mantidos.

## 1.3.0 (2026-12-29)

Testada só com API simulada.

### Corrigido

- Contratação e encerramento feitos pela ResellerClub terminavam como "não confirmou" quando a resposta vinha em formato desconhecido. Agora o addon consulta a ResellerClub por alguns segundos e conclui sozinho se houver prova: na contratação, o pedido informado na resposta (`entityid`) ativo e conferido; no encerramento, o pedido `Deleted`. Sem prova, a pendência continua. Nada é reenviado.
- Criar caixa em domínio sem SPF no DNS culpava a senha. O cliente agora lê que falta confirmar o domínio e qual registro criar.

### Alterado

- Tela das contas de e-mail e da senha redefinida com visual novo.
- Operação de serviço sem confirmação registra no Activity Log e devolve ao WHMCS só um texto fixo, o código HTTP e os nomes dos campos recebidos. O texto da ResellerClub não é repassado.
- A contratação consulta os pedidos do domínio mais uma vez, logo antes do envio.

## 1.2.0 (2026-12-29)

Encaminhamentos, suspensão, reativação e exclusão conferidos na API real. Criar caixa, redefinir e trocar senha, só com API simulada.

### Adicionado

- Contas de e-mail na página do serviço, para o titular: lista com tipo, situação, espaço, destinos e webmail; criar caixa dentro do limite contratado; redefinir e trocar senha; suspender, reativar e excluir; criar encaminhamento e mudar destinos.
- Registro no Activity Log de quem fez cada ação e em qual conta, sem senha.

### Alterado

- O botão **Abrir painel de gerenciamento** e a ação dele no servidor ficam só nos serviços de hospedagem.
- O item **Alterar senha** sai do menu dos serviços de e-mail, onde sempre falhava.
- A resposta de `reset-password` e a senha atual enviada em `change-password` não vão para o Module Log.

## 1.1.1 (2026-12-29)

### Corrigido

- O botão **Abrir painel de gerenciamento** falhava em serviço sem servidor associado (`Server ID not found.`), porque usava o acesso único nativo do WHMCS. Agora ele chama o módulo direto, por POST com token.
- Só o titular do cliente abre o painel, porque ele dá acesso à conta inteira na ResellerClub. Usuário convidado é recusado, mesmo com a permissão de acesso único do WHMCS (`productsso`).

### Removido

- Acesso único nativo (`ServiceSingleSignOn`), que falhava pelo mesmo motivo onde o WHMCS o oferecesse, inclusive para a equipe.

## 1.1.0 (2026-12-29)

Primeira versão deste repositório. Ainda não instalada; testada só com API simulada.

### Corrigido em relação à 1.0.0

- Resposta perdida ou incerta não permite comprar, renovar ou mudar contas duas vezes: a operação fica pendente até a conferência.
- Serviço que muda de cliente no WHMCS não abre mais o painel do dono anterior.
- Clientes ligados por ID, com confirmação do administrador, e não só pelo e-mail.
- Importações que falham no meio podem ser retomadas ou descartadas.
- Renovação usa o período cobrado em cada item de fatura.
- Mover domínio lista os produtos que vão junto e pede confirmação.
- Chave, senhas e tokens ocultados no Module Log e nas mensagens de erro.
- Acesso único ao painel só com o serviço ativo.

### Removido

- Troca de plano pelo addon e envio da senha do cliente à ResellerClub.

## 1.0.0 (2026-12-29)

Não instalar: tem falhas de cobrança duplicada e de acesso entre clientes. Não está neste repositório. Veja [docs/revisao.md](docs/revisao.md).
