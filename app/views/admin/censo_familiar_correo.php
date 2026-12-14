<?php require_once APPROOT . '/views/layouts/header.php'; ?>

<?php if (!empty($data['success'])): ?>
    <div class="alert alert-success"><span><?php echo htmlspecialchars($data['success']); ?></span></div>
<?php endif; ?>
<?php if (!empty($data['error'])): ?>
    <div class="alert alert-danger"><span><?php echo htmlspecialchars($data['error']); ?></span></div>
<?php endif; ?>

<?php
$filas = $data['filas'] ?? [];
$total = (int)($data['total'] ?? 0);
$conCorreo = (int)($data['con_correo'] ?? 0);
$sinCorreo = $total - $conCorreo;
$junta = $data['junta'] ?? null;
?>

<div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:0.75rem; margin-bottom:1rem;">
    <div>
        <h2 style="font-family:var(--font-heading); margin:0 0 0.25rem;">Aviso por correo</h2>
        <p style="margin:0; color:var(--text-muted); font-size:0.9rem;">
            <?php echo htmlspecialchars($junta->nombre ?? 'Organización'); ?>
            · <?php echo $total; ?> respuesta<?php echo $total === 1 ? '' : 's'; ?>
            · <?php echo $conCorreo; ?> con correo
            <?php if ($sinCorreo > 0): ?>
                · <?php echo $sinCorreo; ?> sin correo en la ficha
            <?php endif; ?>
        </p>
    </div>
    <a href="<?php echo URLROOT; ?>/admin/censo_familiar" class="btn btn-secondary btn-sm">Volver al registro</a>
</div>

<div class="card" style="margin-bottom:1rem; padding:1rem;">
    <p style="margin:0; font-size:0.9rem;">
        El formulario de Navidad pidió RUT y teléfono, no correo. Aquí se usa el correo de la ficha del socio con el mismo RUT.
        El aviso sale en un solo envío y cada persona lo recibe en copia oculta: no ve a los demás destinatarios.
    </p>
    <?php if (empty($data['smtp_ok'])): ?>
        <p style="margin:0.75rem 0 0; color:#fbbf24;">El servidor no tiene correo configurado. Puede revisar el texto, pero el envío no saldrá hasta que SMTP esté activo.</p>
    <?php endif; ?>
</div>

<form action="<?php echo URLROOT; ?>/admin/censo_familiar_correo" method="POST" id="formCorreoCenso" class="cb-loading-form cb-loading-form--long" data-loading-title="Enviando correo" data-loading-message="Esto puede tardar unos segundos.">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($data['csrf_token'] ?? ''); ?>">
    <input type="hidden" name="accion" id="accionCorreo" value="prueba">

    <div class="card card-primary" style="margin-bottom:1rem;">
        <div class="form-group" style="margin-bottom:1rem;">
            <label class="form-label" for="asunto">Asunto</label>
            <input type="text" class="form-control" id="asunto" name="asunto" maxlength="180" required
                   value="<?php echo htmlspecialchars($data['asunto'] ?? ''); ?>">
        </div>
        <div class="form-group" style="margin:0;">
            <label class="form-label" for="cuerpo">Mensaje</label>
            <textarea class="form-control" id="cuerpo" name="cuerpo" rows="22" required style="font-family:Georgia,serif; line-height:1.45;"><?php echo htmlspecialchars($data['cuerpo'] ?? ''); ?></textarea>
        </div>
    </div>

    <div class="card card-primary" style="margin-bottom:1rem;">
        <div style="display:flex; flex-wrap:wrap; align-items:end; gap:0.75rem; justify-content:space-between;">
            <div class="form-group" style="margin:0; flex:1; min-width:240px; max-width:420px;">
                <label class="form-label" for="prueba_para">Correo de prueba</label>
                <input type="email" class="form-control" id="prueba_para" name="prueba_para"
                       value="<?php echo htmlspecialchars($data['prueba_para'] ?? ''); ?>"
                       placeholder="su correo">
            </div>
            <button type="submit" class="btn btn-secondary" onclick="document.getElementById('accionCorreo').value='prueba';">
                Enviar correo de prueba
            </button>
        </div>
        <p style="margin:0.75rem 0 0; font-size:0.85rem; color:var(--text-muted);">
            La prueba llega solo a esa dirección, con el asunto y el mensaje de arriba. Los inscritos no la reciben.
        </p>
    </div>

    <div class="card card-primary">
        <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:0.75rem; margin-bottom:0.75rem;">
            <h3 style="font-family:var(--font-heading); font-size:1.05rem; margin:0;">Inscritos</h3>
            <div style="display:flex; flex-wrap:wrap; gap:0.5rem; align-items:center;">
                <input type="search" id="filtroCorreo" class="form-control" placeholder="Buscar nombre o RUT" style="max-width:220px;">
                <button type="button" class="btn btn-secondary btn-sm" id="btnTodos">Marcar con correo</button>
                <button type="button" class="btn btn-secondary btn-sm" id="btnNinguno">Quitar selección</button>
            </div>
        </div>
        <p style="margin:0 0 0.75rem; font-size:0.85rem; color:var(--text-muted);" id="resumenSeleccion"></p>

        <?php if ($filas === []): ?>
            <p style="margin:0; color:var(--text-muted);">No hay respuestas en este registro.</p>
        <?php else: ?>
            <div style="max-height:420px; overflow:auto; border:1px solid var(--border-color); border-radius:8px;">
                <table class="table" style="margin:0;">
                    <thead>
                        <tr>
                            <th style="width:2.5rem;"></th>
                            <th>Nombre</th>
                            <th>RUT</th>
                            <th>Correo</th>
                            <th>Teléfono</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($filas as $fila):
                            $email = trim((string)($fila->email ?? ''));
                            $tiene = filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
                            $buscar = mb_strtolower(trim((string)$fila->nombre . ' ' . (string)$fila->rut . ' ' . $email), 'UTF-8');
                        ?>
                            <tr data-buscar="<?php echo htmlspecialchars($buscar); ?>">
                                <td>
                                    <?php if ($tiene): ?>
                                        <input type="checkbox" class="chk-correo" name="ids[]" value="<?php echo (int)$fila->id; ?>" checked>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars((string)$fila->nombre); ?></td>
                                <td><?php echo htmlspecialchars((string)$fila->rut); ?></td>
                                <td>
                                    <?php if ($tiene): ?>
                                        <?php echo htmlspecialchars($email); ?>
                                    <?php else: ?>
                                        <span style="color:var(--text-muted);">Sin correo en la ficha</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars((string)$fila->telefono); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <div style="margin-top:1rem; display:flex; flex-wrap:wrap; gap:0.5rem; align-items:center;">
            <button type="button" class="btn btn-primary" id="btnEnviarSeleccion">
                Enviar a los seleccionados
            </button>
            <span style="font-size:0.85rem; color:var(--text-muted);">Puede desmarcar a quienes no quiera incluir.</span>
        </div>
    </div>
</form>

<script>
(function () {
    var checks = function () { return document.querySelectorAll('.chk-correo'); };
    var resumen = document.getElementById('resumenSeleccion');
    function pintar() {
        var todos = checks();
        var n = 0;
        todos.forEach(function (el) { if (el.checked) n++; });
        if (resumen) {
            resumen.textContent = n + ' seleccionado' + (n === 1 ? '' : 's') + ' de ' + todos.length + ' con correo.';
        }
    }
    document.getElementById('btnTodos')?.addEventListener('click', function () {
        checks().forEach(function (el) { el.checked = true; });
        pintar();
    });
    document.getElementById('btnNinguno')?.addEventListener('click', function () {
        checks().forEach(function (el) { el.checked = false; });
        pintar();
    });
    document.getElementById('filtroCorreo')?.addEventListener('input', function () {
        var q = (this.value || '').toLowerCase().trim();
        document.querySelectorAll('#formCorreoCenso tbody tr').forEach(function (tr) {
            var texto = tr.getAttribute('data-buscar') || '';
            tr.style.display = (q === '' || texto.indexOf(q) !== -1) ? '' : 'none';
        });
    });
    document.getElementById('formCorreoCenso')?.addEventListener('change', function (ev) {
        if (ev.target && ev.target.classList.contains('chk-correo')) pintar();
    });
    document.getElementById('btnEnviarSeleccion')?.addEventListener('click', function () {
        var n = 0;
        checks().forEach(function (el) { if (el.checked) n++; });
        if (n === 0) {
            window.alert('Seleccione al menos una persona con correo.');
            return;
        }
        var ok = window.confirm('Se enviará el mensaje a ' + n + ' persona' + (n === 1 ? '' : 's') + ' marcada' + (n === 1 ? '' : 's') + '. Cada una lo recibe sin ver a los demás destinatarios.');
        if (!ok) {
            return;
        }
        var accion = document.getElementById('accionCorreo');
        if (accion) accion.value = 'enviar';
        var form = document.getElementById('formCorreoCenso');
        if (!form) return;
        form.noValidate = true;
        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
        } else {
            form.submit();
        }
    });
    pintar();
})();
</script>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>
