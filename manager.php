<?php
require __DIR__ . '/config.php';

$me = current_user();
$isManager = $me && $me['role'] === 'manager';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'login') {
        $login = trim($_POST['login'] ?? '');
        $pass  = $_POST['password'] ?? '';
        $stmt = $pdo->prepare("SELECT * FROM users WHERE login = ? AND status = 'active'");
        $stmt->execute([$login]);
        $found = $stmt->fetch();
        if ($found && $found['role'] === 'manager' && password_verify($pass, $found['password'])) {
            $_SESSION['user'] = [
                'id' => (int)$found['id'],
                'name' => $found['name'],
                'login' => $found['login'],
                'role' => 'manager',
            ];
            flash_set('Xush kelibsiz, ' . $found['name'] . '!');
        } else {
            flash_set('Login yoki parol noto\'g\'ri, yoki menejer huquqi yo\'q.', 'error');
        }
        redirect('manager.php');
    }

    if ($isManager) {
        if ($action === 'booking_status') {
            $id = (int)($_POST['id'] ?? 0);
            $status = $_POST['status'] ?? '';
            if (in_array($status, ['approved', 'rejected', 'active', 'completed', 'cancelled'], true)) {
                $update = $pdo->prepare('UPDATE bookings SET status = ? WHERE id = ?');
                $update->execute([$status, $id]);
                flash_set('Buyurtma holati yangilandi.');
            }
            redirect('manager.php');
        }

        if ($action === 'handover') {
            $id = (int)($_POST['booking_id'] ?? 0);
            $insert = $pdo->prepare('INSERT INTO handovers (booking_id, action, car_condition, fuel_level, note) VALUES (?, ?, ?, ?, ?)');
            $insert->execute([
                $id,
                $_POST['action_type'] ?? '',
                $_POST['condition'] ?? '',
                $_POST['fuel'] ?? '',
                trim($_POST['note'] ?? ''),
            ]);
            if (($_POST['action_type'] ?? '') === 'Mijozga topshirish') {
                $pdo->prepare("UPDATE bookings SET status = 'active' WHERE id = ? AND status = 'approved'")->execute([$id]);
            }
            flash_set('Mashina holati bazaga saqlandi.');
            redirect('manager.php');
        }

        if ($action === 'fine') {
            $id = (int)($_POST['booking_id'] ?? 0);
            $insert = $pdo->prepare('INSERT INTO fines (booking_id, deposit_status, amount, reason) VALUES (?, ?, ?, ?)');
            $insert->execute([
                $id,
                $_POST['deposit'] ?? '',
                (int)($_POST['amount'] ?? 0),
                $_POST['reason'] ?? '',
            ]);
            flash_set('Jarima bazaga qayd etildi.');
            redirect('manager.php');
        }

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
                        flash_set($model . ' rasmi bilan bazaga qo\'shildi.');
                    }
                }
            }
            redirect('manager.php');
        }
    }
}

$pending = (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE status = 'pending'")->fetchColumn();
$toGive  = (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE status = 'approved'")->fetchColumn();
$toBack  = (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE status = 'active'")->fetchColumn();

$bookings = $pdo->query(
    'SELECT b.*, u.name AS client, c.model FROM bookings b '
    . 'JOIN users u ON u.id = b.user_id JOIN cars c ON c.id = b.car_id ORDER BY b.id DESC'
)->fetchAll();
$cars = $pdo->query('SELECT * FROM cars ORDER BY id')->fetchAll();
?>
<!DOCTYPE html>
<html lang="uz">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Avto Ijara - Menejer</title>
<link rel="stylesheet" href="manager.css">
</head>
<body>
<aside class="side">
  <div class="brand">AvtoIjara<span>Menejer paneli</span></div>
  <nav>
    <a href="#buyurtmalar">Buyurtmalar</a>
    <a href="#mashinalar">Mashinalar</a>
    <a href="#topshirish">Topshirish va qaytarib olish</a>
    <a href="#jarima">Depozit va jarima</a>
    <div class="role-switch">
      <span>Panellar</span>
      <a href="user.php">Foydalanuvchi paneli</a>
      <a href="manager.php" aria-current="page">Menejer paneli</a>
      <a href="admin.php">Administrator paneli</a>
    </div>
    <?php if ($isManager): ?><a href="logout.php">Chiqish</a><?php endif; ?>
  </nav>
</aside>

<main>
  <h1>Bugungi ish</h1>
  <?php if ($isManager) { echo flash_html(); } ?>
  <div class="counts">
    <div><b><?= $pending ?></b> yangi buyurtma</div>
    <div><b><?= $toGive ?></b> topshiriladi</div>
    <div><b><?= $toBack ?></b> qaytariladi</div>
  </div>

  <section id="buyurtmalar">
    <h2>Buyurtmalar <small>(bazadan)</small></h2>
    <table>
      <thead><tr><th>№</th><th>Mijoz</th><th>Mashina</th><th>Muddat</th><th>Summa</th><th>Holat</th><th>Amal</th></tr></thead>
      <tbody>
        <?php foreach ($bookings as $booking): ?>
        <tr>
          <td><?= e($booking['code']) ?></td>
          <td><?= e($booking['client']) ?></td>
          <td><?= e($booking['model']) ?></td>
          <td><?= e(date('d.m', strtotime($booking['start_date']))) ?> - <?= e(date('d.m', strtotime($booking['end_date']))) ?></td>
          <td><?= e(money($booking['total'])) ?></td>
          <td><span class="st <?= e(status_class($booking['status'])) ?>"><?= e(status_label($booking['status'])) ?></span></td>
          <td class="acts">
            <?php if ($isManager && $booking['status'] === 'pending'): ?>
              <form method="post" class="acts">
                <input type="hidden" name="action" value="booking_status">
                <input type="hidden" name="id" value="<?= e($booking['id']) ?>">
                <input type="hidden" name="status" value="approved">
                <button class="yes" type="submit">Tasdiqlash</button>
              </form>
              <form method="post" class="acts">
                <input type="hidden" name="action" value="booking_status">
                <input type="hidden" name="id" value="<?= e($booking['id']) ?>">
                <input type="hidden" name="status" value="rejected">
                <button class="no" type="submit">Rad etish</button>
              </form>
            <?php else: ?>
              <span class="muted">—</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$bookings): ?><tr><td colspan="7">Buyurtma yo'q.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </section>

  <section id="mashinalar" class="card">
    <h2>Mashinalar <small>(rasm bilan qo'shing)</small></h2>
    <table>
      <thead><tr><th>Rasm</th><th>Mashina</th><th>Yil</th><th>Yoqilg'i</th><th>Narx / kun</th><th>Holat</th></tr></thead>
      <tbody>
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
        </tr>
        <?php endforeach; ?>
        <?php if (!$cars): ?><tr><td colspan="6">Bazada mashina yo'q.</td></tr><?php endif; ?>
      </tbody>
    </table>

    <?php if ($isManager): ?>
    <form class="grid" method="post" enctype="multipart/form-data">
      <input type="hidden" name="action" value="add_car">
      <label>Marka va model <input name="model" type="text" required placeholder="Toyota Camry"></label>
      <label>Yil <input name="year" type="number" required placeholder="2023" min="2000" max="2030"></label>
      <label>Yoqilg'i turi
        <select name="fuel"><option>Benzin</option><option>Gaz</option><option>Elektr</option></select>
      </label>
      <label>Narx (kuniga) <input name="price_per_day" type="number" required placeholder="400000"></label>
      <label class="wide">Rasm <input name="image" type="file" accept="image/jpeg,image/png,image/webp,image/gif"></label>
      <button type="submit">Mashinani rasm bilan qo'shish</button>
    </form>
    <p class="muted">JPG, PNG, WebP yoki GIF · maksimal 5 MB</p>
    <?php endif; ?>
  </section>

  <section id="topshirish" class="card">
    <h2>Mashinani topshirish va qaytarib olish</h2>
    <form class="grid" method="post">
      <input type="hidden" name="action" value="handover">
      <label>Buyurtma raqami
        <select name="booking_id" required>
          <?php foreach ($bookings as $booking): ?>
            <option value="<?= e($booking['id']) ?>"><?= e($booking['code']) ?> — <?= e($booking['model']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Amal
        <select name="action_type"><option>Mijozga topshirish</option><option>Mijozdan qaytarib olish</option></select>
      </label>
      <label>Mashina holati
        <select name="condition"><option value="Yaxshi">Yaxshi</option><option value="Shikastlangan">Shikastlangan</option><option value="Ta'mirda">Ta'mirda</option></select>
      </label>
      <label>Yoqilg'i darajasi
        <select name="fuel"><option>To'liq</option><option>Yarim</option><option>Kam</option></select>
      </label>
      <label class="wide">Izoh <textarea name="note" rows="3" placeholder="Masalan: old bamperda kichik chizilish"></textarea></label>
      <button type="submit">Holatni saqlash</button>
    </form>
  </section>

  <section id="jarima" class="card">
    <h2>Depozit va jarima</h2>
    <form class="grid" method="post">
      <input type="hidden" name="action" value="fine">
      <label>Buyurtma raqami
        <select name="booking_id" required>
          <?php foreach ($bookings as $booking): ?>
            <option value="<?= e($booking['id']) ?>"><?= e($booking['code']) ?> — <?= e($booking['model']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Depozit holati
        <select name="deposit"><option>To'liq qaytariladi</option><option>Qisman ushlab qolinadi</option><option>To'liq ushlab qolinadi</option></select>
      </label>
      <label>Jarima summasi (so'm) <input type="number" name="amount" placeholder="0" min="0"></label>
      <label>Sabab
        <select name="reason"><option>Kechikish</option><option>Shikast</option><option>Yoqilg'i yetishmasligi</option><option>Boshqa</option></select>
      </label>
      <button type="submit">Jarimani qayd etish</button>
    </form>
  </section>
</main>

<?php if (!$isManager): ?>
<div class="auth-overlay" id="authOverlay">
  <form class="auth-card" method="post">
    <input type="hidden" name="action" value="login">
    <h2>Menejer paneliga kirish</h2>
    <p>Buyurtmalarni boshqarish uchun bazadagi login va parolingizni kiriting.</p>
    <label>Login <input name="login" type="text" required placeholder="manager"></label>
    <label>Parol <input name="password" type="password" required placeholder="••••"></label>
    <?= flash_html() ?>
    <button type="submit">Kirish</button>
    <p class="auth-hint">Demo kirish: <b>manager</b> / <b>manager123</b></p>
    <a class="auth-back" href="index.php">Bosh sahifaga qaytish</a>
  </form>
</div>
<?php endif; ?>
</body>
</html>
