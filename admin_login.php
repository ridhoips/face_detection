<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/ui.php';

if (!empty($_SESSION['admin_logged_in'])) {
    header('Location: admin_enroll.php');
    exit;
}

$errorMsg = '';
$loginInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $loginInput = trim($_POST['email'] ?? $_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($loginInput === '' || $password === '') {
        $errorMsg = 'Email / username dan password admin wajib diisi.';
    } else {
        $stmt = $conn->prepare("
            SELECT id, username, email, password_hash, nama_lengkap
            FROM admins
            WHERE email = ? OR username = ?
            LIMIT 1
        ");
        if ($stmt) {
            $stmt->bind_param('ss', $loginInput, $loginInput);
            $stmt->execute();
            $res = $stmt->get_result();
            $admin = $res ? $res->fetch_assoc() : null;
            $stmt->close();

            if ($admin && password_verify($password, $admin['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['admin_logged_in'] = true;
                $_SESSION['admin_id'] = (int)$admin['id'];
                $_SESSION['admin_username'] = $admin['username'];
                $_SESSION['admin_email'] = $admin['email'] ?? '';
                $_SESSION['admin_nama'] = $admin['nama_lengkap'];
                header('Location: admin_enroll.php');
                exit;
            }
            $errorMsg = 'Email / username atau password admin salah.';
        } else {
            $errorMsg = 'Gagal memeriksa akun admin.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Login Admin - FTI Face Auth</title>
  <link rel="stylesheet" href="assets/style.css" />
</head>
<body>
  <?php renderTopbar('admin_login'); ?>

  <main class="container main-grid">
    <section class="card">
      <div class="eyebrow">PORTAL ADMIN &bull; ADMIN_LOGIN.PHP</div>
      <h2>Masuk Administrator FTI</h2>
      <p class="muted">
        Masuk menggunakan akun administrator untuk membuka halaman pendaftaran foto &amp; NIK/NPM mahasiswa FTI.
      </p>

      <?php if ($errorMsg !== ''): ?>
        <div class="status-pill full-pill err"><?= e($errorMsg) ?></div>
      <?php endif; ?>

      <form method="POST" action="admin_login.php" class="form-stack">
        <div class="field">
          <label for="email">Email / Username Admin</label>
          <input
            type="text"
            id="email"
            name="email"
            placeholder="admin@fti.ac.id atau admin_fti"
            autocomplete="username"
            value="<?= e($loginInput) ?>"
            required
          />
        </div>

        <div class="field">
          <label for="password">Password Admin</label>
          <input
            type="password"
            id="password"
            name="password"
            placeholder="Masukkan password"
            autocomplete="current-password"
            required
          />
        </div>

        <button type="submit" class="btn btn-primary btn-full">Masuk ke Panel Admin</button>
      </form>
    </section>

    <section class="card">
      <h2>Kredensial &amp; Keamanan</h2>

      <div class="demo-code-box">
        <div class="demo-code-title">Akun Demo Default (<code>admins</code>):</div>
        <div class="demo-kv">
          <div class="demo-kv-row">
            <span class="demo-kv-key">email:</span>
            <span class="demo-kv-val">admin@fti.ac.id</span>
          </div>
          <div class="demo-kv-row">
            <span class="demo-kv-key">username:</span>
            <span class="demo-kv-val">admin_fti</span>
          </div>
          <div class="demo-kv-row">
            <span class="demo-kv-key">password:</span>
            <span class="demo-kv-val">admin123</span>
          </div>
        </div>
      </div>

      <p class="muted" style="margin-bottom: 0;">
        Di backend PHP, sandi diverifikasi memakai <code>password_verify()</code> terhadap kolom <code>password_hash</code> (<code>$2y$10$...</code>). Setelah login berhasil, kamu langsung masuk ke <code>admin_enroll.php</code>.
      </p>
    </section>
  </main>
</body>
</html>
