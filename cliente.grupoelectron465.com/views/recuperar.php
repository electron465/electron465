<?php
$pageTitle = 'Recuperar Contraseña';
$showHeader = false;

$error = '';
$emailHint = '';
$accion = $_POST['accion'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($accion === 'documento') {
        $result = $auth->iniciarRecuperacion($_POST['documento_id'] ?? '');
        if ($result['success']) {
            header('Location: ' . url('recuperar'));
            exit;
        }
        $error = $result['error'];

    } elseif ($accion === 'correo') {
        $result = $auth->verificarCorreoRecuperacion($_POST['email'] ?? '');
        if ($result['success']) {
            header('Location: ' . url('recuperar'));
            exit;
        }
        $error = $result['error'];
        if (!empty($result['reiniciar'])) {
            $auth->cancelarRecuperacion();
        }

    } elseif ($accion === 'password') {
        $result = $auth->restablecerPasswordRecuperacion($_POST['password'] ?? null, $_POST['confirm_password'] ?? null);
        if ($result['success']) {
            header('Location: ' . url('login') . '?message=' . urlencode($result['message']));
            exit;
        }
        $error = $result['error'];
        if (!empty($result['reiniciar'])) {
            $auth->cancelarRecuperacion();
        }

    } elseif ($accion === 'cancelar') {
        $auth->cancelarRecuperacion();
        header('Location: ' . url('login'));
        exit;
    }
}

// Paso actual según el estado guardado en sesión
$rec = $auth->recuperacionVigente();
if ($rec === null) {
    $paso = 'documento';
} elseif (!$rec['verificado']) {
    $paso = 'correo';
    $emailHint = $rec['email_hint'] ?? '';
} else {
    $paso = 'password';
}

ob_start();
?>
<div class="login-container">
    <div class="login-card">
        <div class="logo-container">
            <img src="<?php echo url('assets/images/logo.png'); ?>" alt="Logo" class="login-logo">
        </div>
        <h2>Recuperar Contraseña</h2>

        <?php if ($error): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <?php if ($paso === 'documento'): ?>
            <p class="subtitle">Paso 1 de 3 · Indica tu número de documento de identidad</p>
            <form method="POST" action="" id="recuperarDocumentoForm">
                <input type="hidden" name="accion" value="documento">
                <div class="form-group">
                    <label for="documento_id">Documento de Identidad</label>
                    <input type="text" id="documento_id" name="documento_id" class="form-control" required
                           placeholder="Ej: 800029300" value="<?php echo isset($_POST['documento_id']) ? htmlspecialchars($_POST['documento_id']) : ''; ?>">
                </div>
                <button type="submit" class="btn btn-primary btn-block">Continuar</button>
            </form>

        <?php elseif ($paso === 'correo'): ?>
            <p class="subtitle">
                Paso 2 de 3 · Escribe el correo electrónico completo con el que te registraste
                <?php if ($emailHint): ?>
                <br><small style="color: #666; font-size: 0.9em;">Pista: <?php echo htmlspecialchars($emailHint); ?></small>
                <?php endif; ?>
            </p>
            <form method="POST" action="" id="recuperarCorreoForm">
                <input type="hidden" name="accion" value="correo">
                <div class="form-group">
                    <label for="email">Correo Electrónico Completo</label>
                    <input type="email" id="email" name="email" class="form-control" required
                           placeholder="ejemplo@correo.com" autocomplete="off">
                </div>
                <button type="submit" class="btn btn-primary btn-block">Verificar correo</button>
            </form>

        <?php else: ?>
            <p class="subtitle">Paso 3 de 3 · Crea tu nueva contraseña</p>
            <form method="POST" action="" id="recuperarPasswordForm">
                <input type="hidden" name="accion" value="password">
                <div class="form-group">
                    <label for="password">Nueva Contraseña</label>
                    <input type="password" id="password" name="password" class="form-control" required
                           placeholder="Mínimo 6 caracteres" minlength="6" autocomplete="new-password">
                </div>
                <div class="form-group">
                    <label for="confirm_password">Confirmar Contraseña</label>
                    <input type="password" id="confirm_password" name="confirm_password" class="form-control" required
                           placeholder="Repite la contraseña" minlength="6" autocomplete="new-password">
                </div>
                <button type="submit" class="btn btn-primary btn-block">Guardar nueva contraseña</button>
            </form>
        <?php endif; ?>

        <?php if ($paso !== 'documento'): ?>
        <form method="POST" action="" class="form-footer" style="margin-top: 12px;">
            <input type="hidden" name="accion" value="cancelar">
            <button type="submit" class="link-help-alert">Cancelar y volver</button>
        </form>
        <?php endif; ?>

        <div class="form-footer">
            <p><a href="<?php echo url('login'); ?>">Volver al login</a></p>
        </div>
    </div>
</div>
<?php
$content = ob_get_clean();
include VIEWS_PATH . '/layout.php';
?>
