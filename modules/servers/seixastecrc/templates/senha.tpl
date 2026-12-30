<div class="alert alert-success" role="status">Senha de <strong>{$conta|escape}</strong> redefinida.</div>
<div class="form-group">
    <label for="rc-senha-nova">Senha nova</label>
    <input id="rc-senha-nova" class="form-control" type="text" value="{$senha_nova|escape nofilter}" readonly autocomplete="off" spellcheck="false">
    <small class="form-text text-muted">Copie agora: ela aparece só nesta tela e não fica guardada. Programas e celulares com a senha antiga precisam ser atualizados.</small>
</div>
<p><a class="btn btn-primary" href="clientarea.php?action=productdetails&amp;id={$servico}">Já copiei, voltar às contas</a></p>
