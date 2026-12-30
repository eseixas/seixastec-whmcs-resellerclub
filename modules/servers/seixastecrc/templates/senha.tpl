{literal}<style>
.rc-pwd-card {
    --rc-primary: #2b6cb0;
    --rc-primary-hover: #235893;
    --rc-success: #2f855a;
    --rc-success-bg: #f0fff4;
    --rc-success-border: #c6f6d5;
    --rc-warn: #9c4221;
    --rc-warn-bg: #fffaf0;
    --rc-warn-border: #fbd38d;
    --rc-text: #1a202c;
    --rc-text-muted: #4a5568;
    --rc-surface: #f7fafc;
    --rc-border: #e2e8f0;
    --rc-border-strong: #cbd5e1;
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
    max-width: 560px;
    background: #ffffff;
    border: 1px solid var(--rc-border);
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.06);
    overflow: hidden;
    color: var(--rc-text);
    line-height: 1.45;
    font-size: 14px;
    text-align: left;
}
.rc-pwd-card *, .rc-pwd-card *::before, .rc-pwd-card *::after { box-sizing: border-box; }
.rc-pwd-head {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 18px 22px;
    background: var(--rc-success-bg);
    border-bottom: 1px solid var(--rc-success-border);
}
.rc-pwd-badge {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: #ffffff;
    color: var(--rc-success);
    border: 1px solid var(--rc-success-border);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.rc-pwd-badge svg { width: 20px; height: 20px; }
.rc-pwd-title { margin: 0; font-size: 17px; font-weight: 700; color: #22543d; line-height: 1.25; }
.rc-pwd-account { margin: 2px 0 0; font-size: 13.5px; color: #276749; overflow-wrap: anywhere; }
.rc-pwd-body { padding: 22px; }
.rc-pwd-label {
    display: block;
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--rc-text-muted);
    margin-bottom: 8px;
}
.rc-pwd-box {
    display: flex;
    align-items: stretch;
    gap: 8px;
    margin-bottom: 16px;
}
.rc-pwd-input {
    flex: 1 1 auto;
    min-width: 0;
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 20px;
    font-weight: 600;
    letter-spacing: 0.03em;
    color: var(--rc-text);
    background: var(--rc-surface);
    border: 1.5px solid var(--rc-border-strong);
    border-radius: 8px;
    padding: 12px 14px;
    line-height: 1.3;
    min-height: 52px;
}
.rc-pwd-input:focus {
    outline: none;
    border-color: var(--rc-primary);
    box-shadow: 0 0 0 3px rgba(43, 108, 176, 0.16);
}
.rc-pwd-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    font-family: inherit;
    font-size: 14px;
    font-weight: 600;
    padding: 10px 16px;
    min-height: 44px;
    border-radius: 8px;
    border: 1px solid transparent;
    cursor: pointer;
    text-decoration: none;
    white-space: nowrap;
    text-align: center;
    transition: background-color 0.15s ease, border-color 0.15s ease;
}
.rc-pwd-btn:hover { text-decoration: none; }
.rc-pwd-btn svg { width: 16px; height: 16px; flex-shrink: 0; }
.rc-pwd-btn-copy {
    background: #ffffff;
    border-color: var(--rc-border-strong);
    color: var(--rc-text);
    min-height: 52px;
}
.rc-pwd-btn-copy:hover { background: var(--rc-surface); border-color: #94a3b8; }
.rc-pwd-btn-copy.rc-copied {
    background: var(--rc-success-bg);
    border-color: var(--rc-success-border);
    color: var(--rc-success);
}
.rc-pwd-btn-primary {
    background: var(--rc-primary);
    border-color: var(--rc-primary);
    color: #ffffff;
}
.rc-pwd-btn-primary:hover { background: var(--rc-primary-hover); border-color: var(--rc-primary-hover); color: #ffffff; }
.rc-pwd-warn {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 13px 14px;
    background: var(--rc-warn-bg);
    border: 1px solid var(--rc-warn-border);
    border-radius: 8px;
    color: #7b341e;
    font-size: 13.5px;
    margin-bottom: 18px;
}
.rc-pwd-warn svg { width: 18px; height: 18px; color: var(--rc-warn); flex-shrink: 0; margin-top: 1px; }
.rc-pwd-warn p { margin: 0; }
.rc-pwd-foot {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}
.rc-pwd-js-only { display: none; }
.rc-pwd-card.rc-js .rc-pwd-js-only { display: inline-flex; }
.rc-pwd-sr {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    white-space: nowrap;
    border: 0;
}
@media (max-width: 520px) {
    .rc-pwd-head { padding: 16px; }
    .rc-pwd-body { padding: 16px; }
    .rc-pwd-box { flex-direction: column; }
    .rc-pwd-input { font-size: 18px; }
    .rc-pwd-btn-copy, .rc-pwd-btn-primary { width: 100%; min-height: 44px; }
}
@media (prefers-reduced-motion: reduce) {
    .rc-pwd-card * { transition: none !important; animation: none !important; }
}
</style>{/literal}

<div class="rc-pwd-card" id="rc-pwd-card">
    <div class="rc-pwd-head" role="status">
        <span class="rc-pwd-badge" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>
        </span>
        <div>
            <h3 class="rc-pwd-title">Senha redefinida</h3>
            <p class="rc-pwd-account">Conta: <strong>{$conta|escape}</strong></p>
        </div>
    </div>
    <div class="rc-pwd-body">
        <label class="rc-pwd-label" for="rc-senha-nova">Senha nova</label>
        <div class="rc-pwd-box">
            <input id="rc-senha-nova" class="rc-pwd-input" type="text" value="{$senha_nova|escape nofilter}" readonly autocomplete="off" spellcheck="false">
            <button type="button" class="rc-pwd-btn rc-pwd-btn-copy rc-pwd-js-only" id="rc-copiar-senha" aria-label="Copiar senha nova">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                <span id="rc-copiar-texto">Copiar</span>
            </button>
        </div>
        <div class="rc-pwd-warn" role="note">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
            <p><strong>Copie agora:</strong> esta senha aparece só nesta tela e não fica guardada. Programas e celulares com a senha antiga precisam ser atualizados.</p>
        </div>
        <div class="rc-pwd-foot">
            <a class="rc-pwd-btn rc-pwd-btn-primary" href="clientarea.php?action=productdetails&amp;id={$servico}">Já copiei, voltar às contas</a>
        </div>
        <div class="rc-pwd-sr" id="rc-pwd-live" aria-live="polite"></div>
    </div>
</div>

{literal}<script>
(function () {
    "use strict";
    var card = document.getElementById("rc-pwd-card");
    var btn = document.getElementById("rc-copiar-senha");
    var label = document.getElementById("rc-copiar-texto");
    var input = document.getElementById("rc-senha-nova");
    var live = document.getElementById("rc-pwd-live");
    if (!card || !btn || !input) { return; }
    card.classList.add("rc-js");

    var setStatus = function (ok) {
        if (!ok) {
            if (live) { live.textContent = "Não foi possível copiar automaticamente. Selecione a senha e copie manualmente."; }
            return;
        }
        btn.classList.add("rc-copied");
        if (label) { label.textContent = "Copiada!"; }
        if (live) { live.textContent = "Senha copiada."; }
        window.setTimeout(function () {
            btn.classList.remove("rc-copied");
            if (label) { label.textContent = "Copiar"; }
        }, 2200);
    };

    var fallback = function () {
        input.focus();
        input.select();
        var ok = false;
        try { ok = document.execCommand("copy"); } catch (e) { ok = false; }
        setStatus(ok);
    };

    btn.addEventListener("click", function () {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(input.value).then(function () { setStatus(true); }, fallback);
        } else {
            fallback();
        }
    });
})();
</script>{/literal}
