<?php require_once APPROOT . '/views/layouts/header.php'; ?>
<?php
$v = $data['votacion'];
$participaciones = $data['participaciones'] ?? [];
$conCorreo = (int)($data['con_correo'] ?? 0);
?>

<?php if (!empty($data['success'])): ?><div class="alert alert-success"><span><?php echo htmlspecialchars($data['success']); ?></span></div><?php endif; ?>
<?php if (!empty($data['error'])): ?><div class="alert alert-danger"><span><?php echo htmlspecialchars($data['error']); ?></span></div><?php endif; ?>

<div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:0.75rem;margin-bottom:1rem;">
    <p style="margin:0;color:var(--text-muted);font-size:0.9rem;">
        <?php echo count($participaciones); ?> inscrito<?php echo count($participaciones) === 1 ? '' : 's'; ?>
        · <?php echo $conCorreo; ?> con correo
    </p>
    <a href="<?php echo URLROOT; ?>/admin/votacion_ver/<?php echo (int)$v->id; ?>" class="btn btn-secondary btn-sm">Volver a la consulta</a>
</div>

<?php if (empty($data['smtp_ok'])): ?>
    <div class="alert alert-danger"><span>El servidor no tiene correo configurado. Puede revisar el texto, pero el envío no saldrá.</span></div>
<?php endif; ?>

<form action="<?php echo URLROOT; ?>/admin/votacion_aviso/<?php echo (int)$v->id; ?>" method="POST" id="formAvisoVotacion">
    <input type="hidden" name="accion" id="accionAviso" value="prueba">

    <div class="card card-primary" style="margin-bottom:1rem;">
        <div class="form-group" style="margin-bottom:1rem;">
            <label class="form-label" for="asunto">Asunto</label>
            <input type="text" class="form-control" id="asunto" name="asunto" maxlength="180" required
                   value="<?php echo htmlspecialchars($data['asunto'] ?? ''); ?>">
        </div>
        <div class="form-group" style="margin:0;">
            <label class="form-label" for="cuerpo">Mensaje</label>
            <textarea class="form-control" id="cuerpo" name="cuerpo" rows="22" required style="font-family:Georgia,serif;line-height:1.45;"><?php echo htmlspecialchars($data['cuerpo'] ?? ''); ?></textarea>
            <p style="margin:0.6rem 0 0;font-size:0.85rem;color:var(--text-muted);">
                Puede ajustar el texto. Al enviar, queda dentro del formato de ConectaBarrio.
            </p>
        </div>
    </div>

    <div class="card card-primary" style="margin-bottom:1rem;">
        <h3 class="card-title">Prueba de cómo llega el correo</h3>
        <p style="font-size:0.85rem;color:var(--text-muted);margin-top:0;">La prueba llega solo a esta dirección, con el mismo formato que verán los inscritos. Ellos no la reciben.</p>
        <div style="display:flex;flex-wrap:wrap;gap:0.75rem;align-items:end;">
            <div class="form-group" style="margin:0;flex:1;min-width:240px;max-width:420px;">
                <label class="form-label" for="prueba_para">Enviar la prueba a</label>
                <input type="email" class="form-control" id="prueba_para" name="prueba_para"
                       value="<?php echo htmlspecialchars($data['prueba_para'] ?? ''); ?>">
            </div>
            <button type="submit" class="btn btn-secondary" onclick="document.getElementById('accionAviso').value='prueba';">
                Enviar correo de prueba
            </button>
        </div>
    </div>

    <div class="card card-primary">
        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:0.5rem;align-items:center;margin-bottom:0.75rem;">
            <h3 class="card-title" style="margin:0;">Inscritos</h3>
            <div style="display:flex;gap:0.5rem;">
                <button type="button" class="btn btn-secondary btn-sm" id="btnTodosAviso">Marcar con correo</button>
                <button type="button" class="btn btn-secondary btn-sm" id="btnNingunoAviso">Quitar selección</button>
            </div>
        </div>
        <p style="margin:0 0 0.75rem;font-size:0.85rem;color:var(--text-muted);" id="resumenAviso"></p>
        <?php if ($participaciones === []): ?>
            <p style="margin:0;color:var(--text-muted);">Todavía no hay inscritos.</p>
        <?php else: ?>
            <div class="table-responsive" style="max-height:420px;overflow:auto;">
                <table class="table">
                    <thead>
                        <tr>
                            <th></th>
                            <th>Nombre</th>
                            <th>Correo</th>
                            <th>Teléfono</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($participaciones as $p):
                        $email = trim((string)($p->email ?? ''));
                        $tiene = filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
                    ?>
                        <tr>
                            <td>
                                <?php if ($tiene): ?>
                                    <input type="checkbox" class="chk-aviso" name="ids[]" value="<?php echo (int)$p->id; ?>" checked>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars((string)$p->nombre); ?></td>
                            <td>
                                <?php if ($tiene): ?>
                                    <?php echo htmlspecialchars($email); ?>
                                <?php else: ?>
                                    <span style="color:var(--text-muted);">Sin correo</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars((string)($p->telefono ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <div style="margin-top:1rem;">
            <button type="button" class="btn btn-primary" id="btnEnviarAviso">Enviar a los seleccionados</button>
            <span style="font-size:0.85rem;color:var(--text-muted);margin-left:0.5rem;">Cada persona recibe su propio correo y no ve a los demás.</span>
        </div>
    </div>
</form>

<script>
(function () {
    var checks = function () { return document.querySelectorAll('.chk-aviso'); };
    var resumen = document.getElementById('resumenAviso');
    function pintar() {
        var todos = checks();
        var n = 0;
        todos.forEach(function (el) { if (el.checked) n++; });
        if (resumen) resumen.textContent = n + ' seleccionado' + (n === 1 ? '' : 's') + ' de ' + todos.length + ' con correo.';
    }
    document.getElementById('btnTodosAviso')?.addEventListener('click', function () {
        checks().forEach(function (el) { el.checked = true; });
        pintar();
    });
    document.getElementById('btnNingunoAviso')?.addEventListener('click', function () {
        checks().forEach(function (el) { el.checked = false; });
        pintar();
    });
    document.getElementById('formAvisoVotacion')?.addEventListener('change', function (ev) {
        if (ev.target && ev.target.classList.contains('chk-aviso')) pintar();
    });
    document.getElementById('btnEnviarAviso')?.addEventListener('click', function () {
        var n = 0;
        checks().forEach(function (el) { if (el.checked) n++; });
        if (n === 0) {
            window.alert('Seleccione al menos una persona con correo.');
            return;
        }
        var ok = window.confirm('Se enviará el mensaje a ' + n + ' persona' + (n === 1 ? '' : 's') + '. Cada una lo recibe sin ver a los demás.');
        if (!ok) return;
        var accion = document.getElementById('accionAviso');
        if (accion) accion.value = 'enviar';
        var form = document.getElementById('formAvisoVotacion');
        if (!form) return;
        form.noValidate = true;
        if (typeof form.requestSubmit === 'function') form.requestSubmit();
        else form.submit();
    });
    pintar();
})();
</script>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>
