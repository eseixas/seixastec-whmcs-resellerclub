{if $aviso}<div class="alert alert-{$aviso[0]|escape}" role="status">{$aviso[1]|escape}</div>{/if}
{if $indisponivel}
    <div class="alert alert-warning">Os dados do serviço não estão disponíveis agora. Tente de novo em instantes.</div>
{/if}
{if $painel && $ativo && !$indisponivel}
    <form method="post" action="clientarea.php?action=productdetails" target="_blank" rel="noopener">
        {$campo_token nofilter}
        <input type="hidden" name="id" value="{$servico}">
        <input type="hidden" name="modop" value="custom">
        <input type="hidden" name="a" value="painel">
        <p><button type="submit" class="btn btn-primary">Abrir painel de gerenciamento</button></p>
    </form>
{/if}
{if $expira}<p>Válido até {$expira|escape}</p>{/if}
{if $email}
    <h3>Contas de e-mail</h3>
    {if $email.estado == 'restrito'}
        <div class="alert alert-info">Só o titular da conta vê e gerencia as contas de e-mail.</div>
    {elseif $email.estado == 'falha'}
        <div class="alert alert-warning">Não foi possível carregar as contas de e-mail agora. Tente de novo em instantes.</div>
    {else}
        {capture assign=campos}
            {$campo_token nofilter}
            <input type="hidden" name="id" value="{$servico}">
            <input type="hidden" name="modop" value="custom">
            <input type="hidden" name="a" value="email">
            <input type="hidden" name="chave" value="{$email.chave|escape}">
        {/capture}
        {if $email.limite === null}
            <p>Caixas em uso: {$email.caixas}. A quantidade contratada não está registrada: fale com o suporte para criar outra.</p>
        {else}
            <p><strong>{$email.caixas} de {$email.limite} caixas em uso.</strong> Contas só de encaminhamento não ocupam vaga.</p>
        {/if}
        {if !$email.contas}<p>Nenhuma conta criada ainda.</p>{/if}
        {foreach $email.contas as $c}
        <div class="card mb-3">
            <div class="card-body">
                <p class="mb-1"><strong class="text-break">{$c.email|escape}</strong>
                    <span class="badge badge-secondary">{if $c.caixa}Caixa de e-mail{else}Só encaminhamento{/if}</span>
                    <span class="badge badge-{if $c.ativa}success{else}warning{/if}">{$c.situacao|escape}</span></p>
                {if $c.espaco}<p class="mb-1">Espaço usado: {$c.espaco|escape}</p>{/if}
                {if $c.destinos}<p class="mb-1 text-break">Encaminha para: {foreach $c.destinos as $d}{$d|escape}{if !$d@last}, {/if}{/foreach}</p>{/if}
                {if $c.webmail}<p class="mb-1"><a href="{$c.webmail|escape}" target="_blank" rel="noopener noreferrer">Abrir webmail<span class="sr-only"> de {$c.email|escape} em nova aba</span></a></p>{/if}
                <details>
                    <summary class="btn btn-default btn-sm">Gerenciar<span class="sr-only"> {$c.email|escape}</span></summary>
                    {if $c.caixa}
                    <h4 class="h6 mt-3">Redefinir senha</h4>
                    <form method="post" action="clientarea.php?action=productdetails">
                        {$campos nofilter}
                        <input type="hidden" name="operacao" value="redefinir">
                        <input type="hidden" name="email" value="{$c.email|escape}">
                        <p>Gera uma senha nova, mostrada uma única vez. A atual deixa de funcionar.</p>
                        <button type="submit" class="btn btn-default btn-sm">Gerar senha nova</button>
                    </form>
                    <h4 class="h6 mt-3">Trocar senha</h4>
                    <form method="post" action="clientarea.php?action=productdetails">
                        {$campos nofilter}
                        <input type="hidden" name="operacao" value="trocar">
                        <input type="hidden" name="email" value="{$c.email|escape}">
                        <div class="form-group"><label for="rc-atual-{$c@iteration}">Senha atual</label><input id="rc-atual-{$c@iteration}" class="form-control" type="password" name="senha_atual" autocomplete="off" required></div>
                        <div class="form-group"><label for="rc-nova-{$c@iteration}">Senha nova</label><input id="rc-nova-{$c@iteration}" class="form-control" type="password" name="senha" autocomplete="new-password" required></div>
                        <div class="form-group"><label for="rc-repetida-{$c@iteration}">Repita a senha nova</label><input id="rc-repetida-{$c@iteration}" class="form-control" type="password" name="senha_repetida" autocomplete="new-password" required></div>
                        <button type="submit" class="btn btn-default btn-sm">Trocar senha</button>
                    </form>
                    {/if}
                    <h4 class="h6 mt-3">Encaminhamento</h4>
                    {foreach $c.destinos as $d}
                    <form method="post" action="clientarea.php?action=productdetails" class="mb-2">
                        {$campos nofilter}
                        <input type="hidden" name="operacao" value="remover">
                        <input type="hidden" name="email" value="{$c.email|escape}">
                        <input type="hidden" name="destino" value="{$d|escape}">
                        <span class="text-break">{$d|escape}</span>
                        <button type="submit" class="btn btn-default btn-sm">Remover<span class="sr-only"> {$d|escape}</span></button>
                    </form>
                    {/foreach}
                    <form method="post" action="clientarea.php?action=productdetails">
                        {$campos nofilter}
                        <input type="hidden" name="operacao" value="adicionar">
                        <input type="hidden" name="email" value="{$c.email|escape}">
                        <div class="form-group"><label for="rc-destinos-{$c@iteration}">Novos destinos</label><input id="rc-destinos-{$c@iteration}" class="form-control" type="text" name="destinos" inputmode="email" autocapitalize="none" autocomplete="off" required><small class="form-text text-muted">Separe vários endereços por vírgula.</small></div>
                        <button type="submit" class="btn btn-default btn-sm">Adicionar destinos</button>
                    </form>
                    {if $c.ativa}
                    <h4 class="h6 mt-3">Suspender</h4>
                    <form method="post" action="clientarea.php?action=productdetails">
                        {$campos nofilter}
                        <input type="hidden" name="operacao" value="suspender">
                        <input type="hidden" name="email" value="{$c.email|escape}">
                        <p>A conta para de funcionar até você reativá-la.</p>
                        <button type="submit" class="btn btn-default btn-sm">Suspender conta</button>
                    </form>
                    {elseif $c.reativavel}
                    <h4 class="h6 mt-3">Reativar</h4>
                    <form method="post" action="clientarea.php?action=productdetails">
                        {$campos nofilter}
                        <input type="hidden" name="operacao" value="reativar">
                        <input type="hidden" name="email" value="{$c.email|escape}">
                        <button type="submit" class="btn btn-default btn-sm">Reativar conta</button>
                    </form>
                    {/if}
                    <h4 class="h6 mt-3">Excluir</h4>
                    <form method="post" action="clientarea.php?action=productdetails">
                        {$campos nofilter}
                        <input type="hidden" name="operacao" value="excluir">
                        <input type="hidden" name="email" value="{$c.email|escape}">
                        <p class="text-danger">A exclusão pode apagar todas as mensagens e não pode ser desfeita por aqui.</p>
                        <div class="form-group"><label for="rc-excluir-{$c@iteration}">Digite {$c.email|escape} para confirmar</label><input id="rc-excluir-{$c@iteration}" class="form-control" type="text" name="confirmacao" inputmode="email" autocapitalize="none" autocomplete="off" required></div>
                        <button type="submit" class="btn btn-danger btn-sm">Excluir conta</button>
                    </form>
                </details>
            </div>
        </div>
        {/foreach}
        {if $email.limite !== null && $email.caixas >= $email.limite}
        <div class="alert alert-info">Todas as caixas contratadas estão em uso. Para criar outra, contrate mais caixas para este serviço aqui na área do cliente ou fale com o suporte.</div>
        {elseif $email.limite !== null}
        <details class="mb-3">
            <summary class="btn btn-primary">Criar caixa de e-mail</summary>
            <form method="post" action="clientarea.php?action=productdetails" class="mt-3">
                {$campos nofilter}
                <input type="hidden" name="operacao" value="criar">
                <div class="form-group"><label for="rc-criar-conta">Nome da conta</label>
                    <div class="input-group"><input id="rc-criar-conta" class="form-control" type="text" name="nome_conta" autocapitalize="none" autocomplete="off" required><div class="input-group-append"><span class="input-group-text text-break">@{$email.dominio|escape}</span></div></div></div>
                <div class="form-group"><label for="rc-criar-nome">Nome de quem usa</label><input id="rc-criar-nome" class="form-control" type="text" name="nome" autocomplete="off" required></div>
                <div class="form-group"><label for="rc-criar-sobrenome">Sobrenome</label><input id="rc-criar-sobrenome" class="form-control" type="text" name="sobrenome" autocomplete="off" required></div>
                <div class="form-group"><label for="rc-criar-aviso">E-mail para avisos</label><input id="rc-criar-aviso" class="form-control" type="email" name="email_aviso" value="{$email.aviso_para|escape}" required><small class="form-text text-muted">Um endereço que já funcione, diferente da conta nova.</small></div>
                <div class="form-group"><label for="rc-criar-senha">Senha</label><input id="rc-criar-senha" class="form-control" type="password" name="senha" autocomplete="new-password" required></div>
                <div class="form-group"><label for="rc-criar-repetida">Repita a senha</label><input id="rc-criar-repetida" class="form-control" type="password" name="senha_repetida" autocomplete="new-password" required></div>
                <button type="submit" class="btn btn-primary">Criar caixa</button>
            </form>
        </details>
        {/if}
        <details class="mb-3">
            <summary class="btn btn-default">Criar encaminhamento</summary>
            <form method="post" action="clientarea.php?action=productdetails" class="mt-3">
                {$campos nofilter}
                <input type="hidden" name="operacao" value="encaminhar">
                <p>Um endereço sem caixa própria: as mensagens vão só para os destinos.</p>
                <div class="form-group"><label for="rc-enc-conta">Nome da conta</label>
                    <div class="input-group"><input id="rc-enc-conta" class="form-control" type="text" name="nome_conta" autocapitalize="none" autocomplete="off" required><div class="input-group-append"><span class="input-group-text text-break">@{$email.dominio|escape}</span></div></div></div>
                <div class="form-group"><label for="rc-enc-destinos">Destinos</label><input id="rc-enc-destinos" class="form-control" type="text" name="destinos" inputmode="email" autocapitalize="none" autocomplete="off" required><small class="form-text text-muted">Separe vários endereços por vírgula.</small></div>
                <button type="submit" class="btn btn-primary">Criar encaminhamento</button>
            </form>
        </details>
    {/if}
{/if}
{if $registros}
    <h3>Registros DNS</h3>
    <p>Cadastre estes registros onde o DNS do domínio é gerenciado.</p>
    <div class="table-responsive">
        <table class="table table-striped">
            <thead><tr><th scope="col">Tipo</th><th scope="col">Nome</th><th scope="col">Valor</th></tr></thead>
            <tbody>
            {foreach $registros as $r}
                <tr><td>{$r.type|escape}</td><td>{$r.host|escape}</td><td>{$r.value|escape}</td></tr>
            {/foreach}
            </tbody>
        </table>
    </div>
{/if}
