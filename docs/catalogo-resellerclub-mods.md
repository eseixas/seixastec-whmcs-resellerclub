---
title: Catálogo resellerclub-mods x API ResellerClub
date: 2026-12-29
status: inventário do WHMCS concluído
tags: [whmcs, resellerclub]
---
# Catálogo resellerclub-mods x API ResellerClub

Fonte do catálogo: [preços](https://www.resellerclub-mods.com/whmcs/pricing-licensing.php) e [documentação v4](https://www.resellerclub-mods.com/whmcs/online-documentation-v4.php).
Fonte da API: [HTTP API legada](https://manage.resellerclub.com/kb/answer/751), [chaves de produto](https://manage.resellerclub.com/kb/answer/1918) e [REST nova](https://developer.resellerclub.com/documentation).

| Módulo | Tipo | API oficial localizada | Instalado no WHMCS |
| --- | --- | --- | --- |
| ResellerClub Tools (gratuito, 47 utilitários) | addon | domínios, clientes, preços | sim, v2.19.1 |
| LogicBoxes Registrar | registrar | domínios | não encontrado |
| Advanced DNS Interface | gestão | DNS, encaminhamento de domínio | não encontrado |
| Advanced Email Interface | gestão | e-mail gratuito | não encontrado |
| Extended Domain Interface | gestão | contatos, nameservers, privacidade | não encontrado |
| RCM Core Console v4 | addon | produtos, preços | sim, v4.7.1 |
| SSL Certificate | provisionamento | SSL | não encontrado |
| Single Domain Hosting | provisionamento | sim | não encontrado |
| Multi Domain Hosting | provisionamento | sim | não encontrado |
| Reseller Bulk Hosting | provisionamento | sim | não; licença pendente |
| Cloud Hosting | provisionamento | sim | não; licença pendente |
| WordPress Hosting | provisionamento | sim | não encontrado |
| VPS KVM | provisionamento | sim | não encontrado |
| Dedicated Server | provisionamento | sim | não encontrado |
| Business/Enterprise Email | provisionamento | sim | sim, v4.7.0 |
| Google Workspace | provisionamento | sim | não encontrado |
| SiteLock | provisionamento | sim | não encontrado |
| CodeGuard | provisionamento | sim | não encontrado |
| Combo Plan | provisionamento | sim | não encontrado |
| Weebly | provisionamento | chave existe; fornecedor limita a gerenciar e renovar | não encontrado |
| Titan Email | provisionamento | produto existe no painel; sem método nos índices lidos | não encontrado |
| Xcitium Backup | provisionamento | produto existe no painel; sem método nos índices lidos | não encontrado |

## Fatos da API que afetam o projeto
- Legada: `https://httpapi.com/`, parâmetros `auth-userid` e `api-key`. O IP do servidor WHMCS precisa estar liberado (até 3 IPs pelo painel, 30 a 60 min para valer).
- REST nova: cabeçalhos `Authorization: ApiKey ...` e `X-User-Id`, com sandbox. Cobre domínios, contatos, clientes, DNS, pedidos e produtos.
- Segundo o fornecedor, hospedagem, e-mail e SSL continuam na API legada.
