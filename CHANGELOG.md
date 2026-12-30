---
title: Histórico do addon SeixasTec ResellerClub
tags: [whmcs, resellerclub, changelog]
---
# Histórico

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
