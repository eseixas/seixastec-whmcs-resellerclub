{if $indisponivel}
    <div class="alert alert-warning">Os dados do serviço não estão disponíveis agora. Tente de novo em instantes.</div>
{/if}
{if $ativo && !$indisponivel}
    <form method="post" action="clientarea.php?action=productdetails" target="_blank" rel="noopener">
        {$campo_token nofilter}
        <input type="hidden" name="id" value="{$servico}">
        <input type="hidden" name="modop" value="custom">
        <input type="hidden" name="a" value="painel">
        <p><button type="submit" class="btn btn-primary">Abrir painel de gerenciamento</button></p>
    </form>
{/if}
{if $expira}<p>Válido até {$expira|escape}</p>{/if}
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
