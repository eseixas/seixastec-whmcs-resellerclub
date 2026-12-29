{if $indisponivel}
    <div class="alert alert-warning">Os dados do serviço não estão disponíveis agora. Tente de novo em instantes.</div>
{/if}
{if $ativo && !$indisponivel}<p><a class="btn btn-primary" href="clientarea.php?action=productdetails&amp;id={$servico}&amp;dosinglesignon=1" target="_blank" rel="noopener">Abrir painel de gerenciamento</a></p>{/if}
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
