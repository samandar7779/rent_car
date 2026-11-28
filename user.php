<?php
require __DIR__ . '/config.php';

$me = current_user();
$showLogin = isset($_GET['login']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'register') {
        $name   = trim($_POST['name'] ?? '');
        $phone  = normalize_phone($_POST['phone'] ?? '');
        $login  = trim($_POST['login'] ?? '');
        $pass   = $_POST['password'] ?? '';

        if ($name === '' || $phone === '' || $login === '' || strlen($pass) < 4) {
            flash_set('Barcha maydonlarni to\'ldiring, parol kamida 4 belgi bo\'lsin.', 'error');
        } else {
            $check = $pdo->prepare('SELECT id FROM users WHERE login = ? OR phone = ?');
            $check->execute([$login, $phone]);
            if ($check->fetch()) {
                flash_set('Bu login yoki telefon raqami allaqachon ro\'yxatdan o\'tgan. Kirish qismidan foydalaning.', 'error');
            } else {
                $insert = $pdo->prepare("INSERT INTO users (name, phone, login, password, role) VALUES (?, ?, ?, ?, 'user')");
                $insert->execute([$name, $phone, $login, password_hash($pass, PASSWORD_DEFAULT)]);
                $_SESSION['user'] = [
                    'id' => (int)$pdo->lastInsertId(),
                    'name' => $name,
                    'login' => $login,
                    'role' => 'user',
                ];
                flash_set('Ro\'yxatdan o\'tdingiz. Xush kelibsiz!');
            }
        }
        redirect('user.php');
    }

    if ($action === 'login') {
        $phone = normalize_phone($_POST['phone'] ?? '');
        $pass  = $_POST['password'] ?? '';
        $stmt = $pdo->prepare("SELECT * FROM users WHERE phone = ? AND role = 'user' AND status = 'active'");
        $stmt->execute([$phone]);
        $found = $stmt->fetch();
        if ($found && password_verify($pass, $found['password'])) {
            $_SESSION['user'] = [
                'id' => (int)$found['id'],
                'name' => $found['name'],
                'login' => $found['login'],
                'role' => 'user',
            ];
            flash_set('Xush kelibsiz, ' . $found['name'] . '!');
            redirect('user.php');
        }
        flash_set('Telefon raqami yoki parol noto\'g\'ri.', 'error');
        redirect('user.php?login=1');
    }

    if ($action === 'book') {
        if (!$me) {
            redirect('user.php');
        }
        $carId = (int)($_POST['car_id'] ?? 0);
        $start = $_POST['start_date'] ?? '';
        $end   = $_POST['end_date'] ?? '';

        $car = $pdo->prepare('SELECT price_per_day FROM cars WHERE id = ?');
        $car->execute([$carId]);
        $carRow = $car->fetch();

        if (!$carRow || $start === '' || $end === '') {
            flash_set('Mashina va sanalarni to\'g\'ri tanlang.', 'error');
        } else {
            $days = max(1, (int)((new DateTime($end))->diff(new DateTime($start)))->format('%a'));
            $total = $days * (int)$carRow['price_per_day'];
            $code = 'B-' . strtoupper(bin2hex(random_bytes(3)));
            $insert = $pdo->prepare('INSERT INTO bookings (code, user_id, car_id, start_date, end_date, total, status) VALUES (?, ?, ?, ?, ?, ?, \'pending\')');
            $insert->execute([$code, $me['id'], $carId, $start, $end, $total]);
            flash_set($code . ' raqamli buyurtma yuborildi.');
        }
        redirect('user.php');
    }

    if ($action === 'profile') {
        if (!$me) {
            redirect('user.php');
        }
        $name    = trim($_POST['name'] ?? '');
        $phone   = normalize_phone($_POST['phone'] ?? '');
        $license = trim($_POST['driver_license'] ?? '');
        $pass    = $_POST['password'] ?? '';

        if ($pass !== '') {
            $update = $pdo->prepare('UPDATE users SET name = ?, phone = ?, driver_license = ?, password = ? WHERE id = ?');
            $update->execute([$name, $phone, $license, password_hash($pass, PASSWORD_DEFAULT), $me['id']]);
        } else {
            $update = $pdo->prepare('UPDATE users SET name = ?, phone = ?, driver_license = ? WHERE id = ?');
            $update->execute([$name, $phone, $license, $me['id']]);
        }
        $_SESSION['user']['name'] = $name;
        flash_set('Profil ma\'lumotlari saqlandi.');
        redirect('user.php');
    }
}

// Katalog filtrleri
$where = [];
$params = [];
if (!empty($_GET['brand'])) {
    $where[] = 'model LIKE ?';
    $params[] = '%' . $_GET['brand'] . '%';
}
if (!empty($_GET['price'])) {
    if ($_GET['price'] === '300') {
        $where[] = 'price_per_day <= 300000';
    } elseif ($_GET['price'] === '300-600') {
        $where[] = 'price_per_day BETWEEN 300000 AND 600000';
    } elseif ($_GET['price'] === '600') {
        $where[] = 'price_per_day > 600000';
    }
}
if (!empty($_GET['year'])) {
    $where[] = 'year >= ?';
    $params[] = (int)$_GET['year'];
}
if (!empty($_GET['fuel'])) {
    $where[] = 'fuel = ?';
    $params[] = $_GET['fuel'];
}
$sql = 'SELECT * FROM cars' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id';
$carsQuery = $pdo->prepare($sql);
$carsQuery->execute($params);
$cars = $carsQuery->fetchAll();

$orders = [];
$profile = null;
if ($me) {
    $profileQuery = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $profileQuery->execute([$me['id']]);
    $profile = $profileQuery->fetch() ?: $me;

    $ordersQuery = $pdo->prepare('SELECT b.*, c.model FROM bookings b JOIN cars c ON c.id = b.car_id WHERE b.user_id = ? ORDER BY b.id DESC');
    $ordersQuery->execute([$me['id']]);
    $orders = $ordersQuery->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="uz">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Avto Ijara - Foydalanuvchi</title>
<link rel="stylesheet" href="user.css">
</head>
<body>
<header class="top">
  <a class="brand" href="index.php">AvtoIjara</a>
  <nav>
    <a href="#katalog">Katalog</a>
    <a href="#bron">Bron qilish</a>
    <a href="#buyurtmalar">Buyurtmalarim</a>
    <a href="#profil">Profil</a>
    <?php if ($me): ?><a href="logout.php">Chiqish</a><?php endif; ?>
  </nav>
</header>

<section class="hero">
  <h1>Kerakli mashinani tanlang, kunlik ijaraga oling</h1>
  <form class="filter" method="get">
    <label>Marka
      <select name="brand">
        <option value="">Barchasi</option>
        <option value="Chevrolet" <?= ($_GET['brand'] ?? '') === 'Chevrolet' ? 'selected' : '' ?>>Chevrolet</option>
        <option value="Kia" <?= ($_GET['brand'] ?? '') === 'Kia' ? 'selected' : '' ?>>Kia</option>
        <option value="Hyundai" <?= ($_GET['brand'] ?? '') === 'Hyundai' ? 'selected' : '' ?>>Hyundai</option>
        <option value="BYD" <?= ($_GET['brand'] ?? '') === 'BYD' ? 'selected' : '' ?>>BYD</option>
      </select>
    </label>
    <label>Narx (kuniga)
      <select name="price">
        <option value="">Barchasi</option>
        <option value="300" <?= ($_GET['price'] ?? '') === '300' ? 'selected' : '' ?>>300 000 gacha</option>
        <option value="300-600" <?= ($_GET['price'] ?? '') === '300-600' ? 'selected' : '' ?>>300 000 - 600 000</option>
        <option value="600" <?= ($_GET['price'] ?? '') === '600' ? 'selected' : '' ?>>600 000 dan yuqori</option>
      </select>
    </label>
    <label>Yildan boshlab <input type="number" name="year" placeholder="2022" min="2000" max="2026" value="<?= e($_GET['year'] ?? '') ?>"></label>
    <label>Yoqilg'i turi
      <select name="fuel">
        <option value="">Barchasi</option>
        <option value="Benzin" <?= ($_GET['fuel'] ?? '') === 'Benzin' ? 'selected' : '' ?>>Benzin</option>
        <option value="Gaz" <?= ($_GET['fuel'] ?? '') === 'Gaz' ? 'selected' : '' ?>>Gaz</option>
        <option value="Elektr" <?= ($_GET['fuel'] ?? '') === 'Elektr' ? 'selected' : '' ?>>Elektr</option>
      </select>
    </label>
    <button type="submit">Qidirish</button>
  </form>
</section>

<main>
  <?php if ($me) { echo flash_html(); } ?>

  <section id="katalog">
    <h2>Mashinalar katalogi</h2>
    <div class="cars">
      <?php if (!$cars): ?>
        <p>Bu filtrga mos mashina topilmadi.</p>
      <?php endif; ?>
      <?php foreach ($cars as $i => $car): ?>
      <article class="car">
        <div class="photo c<?= ($i % 4) + 1 ?>">
          <?php if (car_image_url($car['image'] ?? null) !== ''): ?>
            <img src="<?= e(car_image_url($car['image'])) ?>" alt="<?= e($car['model']) ?>">
          <?php else: ?>
            <span><?= e($car['model']) ?></span>
          <?php endif; ?>
        </div>
        <p class="meta"><?= e($car['year']) ?> · <?= e($car['fuel']) ?> · <?= e(status_label($car['status'])) ?></p>
        <p class="price"><?= e(money($car['price_per_day'])) ?> so'm / kun</p>
        <a class="btn" href="#bron">Bron qilish</a>
      </article>
      <?php endforeach; ?>
    </div>
  </section>

  <section id="bron" class="panel">
    <h2>Bron qilish</h2>
    <form class="grid" method="post">
      <input type="hidden" name="action" value="book">
      <label>Mashina
        <select name="car_id" required>
          <?php foreach ($cars as $car): ?>
            <option value="<?= e($car['id']) ?>"><?= e($car['model']) ?> — <?= e(money($car['price_per_day'])) ?> so'm</option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Olish sanasi <input type="date" name="start_date" required></label>
      <label>Qaytarish sanasi <input type="date" name="end_date" required></label>
      <button type="submit">Bronni tasdiqlash</button>
    </form>
    <p class="note">Depozit mashina qaytarilganda, shikast bo'lmasa, to'liq qaytariladi.</p>
  </section>

  <section id="buyurtmalar" class="panel">
    <h2>Buyurtmalarim</h2>
    <table>
      <thead><tr><th>№</th><th>Mashina</th><th>Muddat</th><th>Summa</th><th>Holat</th></tr></thead>
      <tbody>
        <?php foreach ($orders as $order): ?>
        <tr>
          <td><?= e($order['code']) ?></td>
          <td><?= e($order['model']) ?></td>
          <td><?= e(date('d.m', strtotime($order['start_date']))) ?> - <?= e(date('d.m', strtotime($order['end_date']))) ?></td>
          <td><?= e(money($order['total'])) ?></td>
          <td><span class="chip <?= e(status_class($order['status'])) ?>"><?= e(status_label($order['status'])) ?></span></td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$orders): ?>
        <tr><td colspan="5">Hali buyurtma yo'q.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </section>

  <section id="profil" class="panel">
    <h2>Profil</h2>
    <form class="grid" method="post">
      <input type="hidden" name="action" value="profile">
      <label>Ism familiya <input type="text" name="name" required value="<?= e($profile['name'] ?? '') ?>"></label>
      <label>Telefon <input type="tel" name="phone" required value="<?= e($profile['phone'] ?? '') ?>"></label>
      <label>Haydovchilik guvohnomasi <input type="text" name="driver_license" value="<?= e($profile['driver_license'] ?? '') ?>"></label>
      <label>Yangi parol <input type="password" name="password" placeholder="O'zgartirmaslik uchun bo'sh qoldiring"></label>
      <button type="submit">O'zgarishlarni saqlash</button>
    </form>
  </section>
</main>
<footer class="foot">
  <div>AvtoIjara · ma'lumotlar bazadan olinadi</div>
  <div class="foot-links">
    <span>Panellar:</span>
    <a href="user.php" aria-current="page">Foydalanuvchi</a>
    <a href="manager.php">Menejer</a>
    <a href="admin.php">Admin</a>
  </div>
</footer>

<?php if (!$me): ?>
<div class="auth-overlay" id="registerOverlay">
  <div class="auth-card">
    <h2 id="authTitle"><?= $showLogin ? 'Login' : "Sign up" ?></h2>
    <p id="authDesc"><?= $showLogin ? 'Telefon raqamingiz va parolingizni kiriting.' : 'AvtoIjara xizmatidan foydalanish uchun ro\'yxatdan o\'ting.' ?></p>

    <div class="auth-tabs" role="tablist">
      <button type="button" id="tabSignup" class="<?= $showLogin ? '' : 'active' ?>" aria-selected="<?= $showLogin ? 'false' : 'true' ?>">Sign up</button>
      <button type="button" id="tabLogin" class="<?= $showLogin ? 'active' : '' ?>" aria-selected="<?= $showLogin ? 'true' : 'false' ?>">Login</button>
    </div>
    <?= flash_html() ?>

    <form class="auth-form" id="registerForm" method="post" <?= $showLogin ? 'hidden' : '' ?>>
      <input type="hidden" name="action" value="register">
      <label>Ism va familiya <input name="name" type="text" required placeholder="Ism Familiya"></label>
      <label>Telefon <input name="phone" type="tel" required placeholder="+998 90 123 45 67"></label>
      <label>Login <input name="login" type="text" required placeholder="login"></label>
      <label>Parol <input name="password" type="password" required minlength="4" placeholder="kamida 4 belgi"></label>
      <button type="submit">Ro'yxatdan o'tish</button>
    </form>

    <form class="auth-form" id="loginForm" method="post" <?= $showLogin ? '' : 'hidden' ?>>
      <input type="hidden" name="action" value="login">
      <label>Telefon raqami <input name="phone" type="tel" required placeholder="+998 90 123 45 67"></label>
      <label>Parol <input name="password" type="password" required placeholder="Ro'yxatdan o'tishda kiritgan parolingiz"></label>
      <button type="submit">Kirish</button>
    </form>

  </div>
</div>

<script>
(function () {
  const login = document.getElementById('loginForm');
  const register = document.getElementById('registerForm');
  const title = document.getElementById('authTitle');
  const desc = document.getElementById('authDesc');
  const tabSignup = document.getElementById('tabSignup');
  const tabLogin = document.getElementById('tabLogin');

  function select(mode) {
    const isLogin = mode === 'login';
    register.hidden = isLogin;
    login.hidden = !isLogin;
    tabSignup.classList.toggle('active', !isLogin);
    tabLogin.classList.toggle('active', isLogin);
    tabSignup.setAttribute('aria-selected', String(!isLogin));
    tabLogin.setAttribute('aria-selected', String(isLogin));
    title.textContent = isLogin ? 'Login' : 'Sign up';
    desc.textContent = isLogin
      ? 'Telefon raqamingiz va parolingizni kiriting.'
      : 'AvtoIjara xizmatidan foydalanish uchun ro\'yxatdan o\'ting.';
  }

  tabSignup.addEventListener('click', function () { select('signup'); });
  tabLogin.addEventListener('click', function () { select('login'); });
  select(<?= $showLogin ? "'login'" : "'signup'" ?>);
})();
</script>
<?php endif; ?>
</body>
</html>
