<?php
require __DIR__ . '/config.php';

$me = current_user();
$isAdmin = $me && $me['role'] === 'admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'login') {
        $login = trim($_POST['login'] ?? '');
        $pass  = $_POST['password'] ?? '';
        $stmt = $pdo->prepare("SELECT * FROM users WHERE login = ? AND status = 'active'");
        $stmt->execute([$login]);
        $found = $stmt->fetch();
        if ($found && $found['role'] === 'admin' && password_verify($pass, $found['password'])) {
            $_SESSION['user'] = [
                'id' => (int)$found['id'],
                'name' => $found['name'],
                'login' => $found['login'],
                'role' => 'admin',
            ];
            flash_set('Xush kelibsiz, ' . $found['name'] . '!');
        } else {
            flash_set('Login yoki parol noto\'g\'ri, yoki administrator huquqi yo\'q.', 'error');
        }
        redirect('admin.php');
    }

    if ($isAdmin) {
        if ($action === 'add_car') {
            $model = trim($_POST['model'] ?? '');
            $year  = (int)($_POST['year'] ?? 0);
            $fuel  = $_POST['fuel'] ?? '';
            $price = (int)($_POST['price_per_day'] ?? 0);
            if ($model === '' || $year < 2000 || $price <= 0) {
                flash_set('Mashina ma\'lumotlarini to\'g\'ri kiriting.', 'error');
            } else {
                $check = $pdo->prepare('SELECT id FROM cars WHERE model = ?');
                $check->execute([$model]);
                if ($check->fetch()) {
                    flash_set('Bu mashina bazada allaqachon bor.', 'error');
                } else {
                    [$image, $uploadError] = upload_car_image($_FILES['image'] ?? []);
                    if ($uploadError !== null) {
                        flash_set($uploadError, 'error');
                    } else {
                        $insert = $pdo->prepare("INSERT INTO cars (model, year, fuel, price_per_day, image, status) VALUES (?, ?, ?, ?, ?, 'free')");
                        $insert->execute([$model, $year, $fuel, $price, $image]);
                        flash_set($image ? $model . ' rasmi bilan bazaga qo\'shildi.' : $model . ' bazaga qo\'shildi.');
                    }
                }
            }
            redirect('admin.php');
        }

        if ($action === 'delete_car') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare('SELECT image FROM cars WHERE id = ?');
            $stmt->execute([$id]);
            $oldImage = $stmt->fetchColumn();
            $pdo->prepare('DELETE FROM cars WHERE id = ?')->execute([$id]);
            if ($oldImage) {
                $file = __DIR__ . '/uploads/' . basename($oldImage);
                if (is_file($file)) {
                    unlink($file);
                }
            }
            flash_set('Mashina bazadan o\'chirildi.');
            redirect('admin.php');
        }

        if ($action === 'update_role') {
            $id = (int)($_POST['id'] ?? 0);
            $role = $_POST['role'] ?? '';
            if (in_array($role, ['user', 'manager', 'admin'], true)) {
                $pdo->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$role, $id]);
                flash_set('Foydalanuvchi roli yangilandi.');
            }
            redirect('admin.php');
        }

        if ($action === 'block_user') {
            $id = (int)($_POST['id'] ?? 0);
            $status = ($_POST['current_status'] ?? '') === 'active' ? 'blocked' : 'active';
            $pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$status, $id]);
            flash_set('Foydalanuvchi holati o\'zgartirildi.');
            redirect('admin.php');
        }
    }
}

if ($isSqlite) {
    $revenue = (int)$pdo->query(
        "SELECT COALESCE(SUM(total), 0) FROM bookings WHERE strftime('%m', created_at) = strftime('%m', 'now') AND strftime('%Y', created_at) = strftime('%Y', 'now')"
    )->fetchColumn();
} else {
    $revenue = (int)$pdo->query(
        "SELECT COALESCE(SUM(total), 0) FROM bookings WHERE MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())"
    )->fetchColumn();
}
$carCount = (int)$pdo->query('SELECT COUNT(*) FROM cars')->fetchColumn();
$activeCount = (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE status = 'active'")->fetchColumn();
$userCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user'")->fetchColumn();

$cars = $pdo->query('SELECT * FROM cars ORDER BY id')->fetchAll();
$users = $pdo->query("SELECT id, name, phone, login, role, status FROM users ORDER BY id")->fetchAll();

if ($isSqlite) {
    $rawMonths = $pdo->query(
        "SELECT strftime('%Y-%m', created_at) ym, SUM(total) total FROM bookings GROUP BY ym ORDER BY ym DESC LIMIT 5"
    )->fetchAll();
} else {
    $rawMonths = $pdo->query(
        "SELECT DATE_FORMAT(created_at, '%Y-%m') ym, SUM(total) total FROM bookings GROUP BY ym ORDER BY ym DESC LIMIT 5"
    )->fetchAll();
}
$months = array_reverse($rawMonths);
$maxTotal = 0;
foreach ($months as $row) {
    $maxTotal = max($maxTotal, (int)$row['total']);
}
?>
<!DOCTYPE html>
<html lang="uz">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Avto Ijara - Administrator</title>
<link rel="stylesheet" href="admin.css">
</head>
<body>
<aside class="side">
  <div class="brand">AvtoIjara<span>Administrator</span></div>
  <nav>
    <a href="#statistika">Statistika</a>
    <a href="#mashinalar">Mashinalar</a>
    <a href="#foydalanuvchilar">Foydalanuvchilar</a>
    <a href="#hisobotlar">Hisobotlar</a>
    <div class="role-switch">
      <span>Panellar</span>
      <a href="user.php">Foydalanuvchi paneli</a>
      <a href="manager.php">Menejer paneli</a>
      <a href="admin.php" aria-current="page">Administrator paneli</a>
    </div>
    <?php if ($isAdmin): ?><a href="logout.php">Chiqish</a><?php endif; ?>
  </nav>
</aside>

<main>
  <?php if ($isAdmin) { echo flash_html(); } ?>

  <section id="statistika">
    <h1>Umumiy ko'rsatkichlar</h1>
    <div class="stats">
      <div class="stat big"><span>Oylik tushum</span><b><?= e(money($revenue)) ?></b><small>so'm</small></div>
      <div class="stat"><span>Mashinalar</span><b id="carCount"><?= $carCount ?></b></div>
      <div class="stat"><span>Faol ijaralar</span><b><?= $activeCount ?></b></div>
      <div class="stat"><span>Foydalanuvchilar</span><b><?= $userCount ?></b></div>
    </div>
  </section>

  <section id="mashinalar">
    <h2>Mashinalarni boshqarish <small>(bazadan)</small></h2>
    <table>
      <thead><tr><th>Rasm</th><th>Mashina</th><th>Yil</th><th>Yoqilg'i</th><th>Narx / kun</th><th>Holat</th><th>Amal</th></tr></thead>
      <tbody id="carTableBody">
        <?php foreach ($cars as $car): ?>
        <tr>
          <td>
            <?php if (car_image_url($car['image'] ?? null) !== ''): ?>
              <img class="car-thumb" src="<?= e(car_image_url($car['image'])) ?>" alt="<?= e($car['model']) ?>">
            <?php else: ?><span class="muted">—</span><?php endif; ?>
          </td>
          <td><?= e($car['model']) ?></td>
          <td><?= e($car['year']) ?></td>
          <td><?= e($car['fuel']) ?></td>
          <td><?= e(money($car['price_per_day'])) ?></td>
          <td><span class="tag <?= e(status_class($car['status'])) ?>"><?= e(status_label($car['status'])) ?></span></td>
          <td class="acts">
            <form method="post" class="acts">
              <input type="hidden" name="action" value="delete_car">
              <input type="hidden" name="id" value="<?= e($car['id']) ?>">
              <button class="del" type="submit">O'chirish</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$cars): ?><tr><td colspan="7">Bazada mashina yo'q.</td></tr><?php endif; ?>
      </tbody>
    </table>

    <form class="grid box" method="post" enctype="multipart/form-data">
      <input type="hidden" name="action" value="add_car">
      <h3>Yangi mashina qo'shish</h3>
      <label>Marka va model <input name="model" type="text" required placeholder="Toyota Camry"></label>
      <label>Yil <input name="year" type="number" required placeholder="2023" min="2000" max="2030"></label>
      <label>Yoqilg'i turi
        <select name="fuel"><option>Benzin</option><option>Gaz</option><option>Elektr</option></select>
      </label>
      <label>Narx (kuniga) <input name="price_per_day" type="number" required placeholder="400000"></label>
      <label>Rasm <input name="image" type="file" accept="image/jpeg,image/png,image/webp,image/gif"></label>
      <button type="submit">Mashinani qo'shish</button>
    </form>
  </section>

  <section id="foydalanuvchilar">
    <h2>Foydalanuvchilarni boshqarish <small>(bazadan)</small></h2>
    <table>
      <thead><tr><th>Ism</th><th>Telefon</th><th>Login</th><th>Rol</th><th>Holat</th><th>Amal</th></tr></thead>
      <tbody>
        <?php foreach ($users as $userRow): ?>
        <tr>
          <td><?= e($userRow['name']) ?></td>
          <td><?= e($userRow['phone']) ?></td>
          <td><?= e($userRow['login']) ?></td>
          <td>
            <form method="post" class="acts">
              <input type="hidden" name="action" value="update_role">
              <input type="hidden" name="id" value="<?= e($userRow['id']) ?>">
              <select name="role">
                <?php foreach (['user' => 'Foydalanuvchi', 'manager' => 'Menejer', 'admin' => 'Admin'] as $key => $label): ?>
                  <option value="<?= e($key) ?>" <?= $userRow['role'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
              </select>
              <button type="submit">Saqlash</button>
            </form>
          </td>
          <td><span class="tag <?= $userRow['status'] === 'active' ? 'free' : 'fix' ?>"><?= $userRow['status'] === 'active' ? 'Faol' : 'Bloklangan' ?></span></td>
          <td class="acts">
            <form method="post" class="acts">
              <input type="hidden" name="action" value="block_user">
              <input type="hidden" name="id" value="<?= e($userRow['id']) ?>">
              <input type="hidden" name="current_status" value="<?= e($userRow['status']) ?>">
              <button class="del" type="submit"><?= $userRow['status'] === 'active' ? 'Bloklash' : 'Faollashtirish' ?></button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </section>

  <section id="hisobotlar">
    <h2>Hisobotlar <small>(buyurtmalar bazasidan)</small></h2>
    <div class="box">
      <p class="cap">Oylar bo'yicha tushum (so'm)</p>
      <div class="bars">
        <?php foreach ($months as $row): ?>
          <?php $height = $maxTotal ? max(6, (int)round(((int)$row['total'] / $maxTotal) * 100)) : 6; ?>
          <div style="--h:<?= $height ?>%">
            <i><?= e(money($row['total'])) ?></i>
            <span><?= e(month_label($row['ym'])) ?></span>
          </div>
        <?php endforeach; ?>
        <?php if (!$months): ?><p>Hali buyurtma yo'q.</p><?php endif; ?>
      </div>
    </div>
  </section>
</main>

<?php if (!$isAdmin): ?>
<div class="auth-overlay" id="authOverlay">
  <form class="auth-card" method="post">
    <input type="hidden" name="action" value="login">
    <h2>Administrator paneliga kirish</h2>
    <p>Mashinalar va foydalanuvchilarni boshqarish uchun bazadagi login va parol kiriting.</p>
    <label>Login <input name="login" type="text" required placeholder="admin"></label>
    <label>Parol <input name="password" type="password" required placeholder="••••"></label>
    <?= flash_html() ?>
    <button type="submit">Kirish</button>
    <p class="auth-hint">Demo kirish: <b>admin</b> / <b>admin123</b></p>
    <a class="auth-back" href="index.php">Bosh sahifaga qaytish</a>
  </form>
</div>
<?php endif; ?>
</body>
</html>
