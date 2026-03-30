<?php
require_once __DIR__ . '/../includes/init.php';

$resellerId = $_SESSION['pending_setup_reseller_id'] ?? null;
if (!$resellerId) redirect(SITE_URL . '/reseller/login.php');

$reseller   = DB::fetch("SELECT * FROM resellers WHERE id=?", [$resellerId]);
if (!$reseller) redirect(SITE_URL . '/reseller/login.php');

$setupAmount = (float)(DB::setting('setup_fee_amount') ?? SETUP_FEE);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $phone = sanitize($_POST['phone'] ?? $reseller['phone']);
    $txId  = 'SETUP_' . $resellerId . '_' . time();

    // Save pending transaction
    DB::query(
        "INSERT INTO transactions (reseller_id, customer_phone, customer_name, amount, type, payment_status) VALUES (?,?,?,?,'setup_fee','pending')",
        [$resellerId, $phone, $reseller['name'], $setupAmount]
    );

    // Initiate PalmPesa STK push
    $result = PalmPesa::initiate([
        'name'         => $reseller['name'],
        'email'        => $reseller['email'],
        'phone'        => $phone,
        'amount'       => $setupAmount,
        'transaction_id' => $txId,
        'address'      => 'Tanzania',
        'postcode'     => '00000',
        'callback_url' => SITE_URL . '/api/palmpesa_callback.php',
    ]);

    if ($result['success']) {
        $_SESSION['setup_order_id'] = $result['order_id'];
        $_SESSION['setup_tx_id']    = $txId;
        redirect(SITE_URL . '/reseller/pay_setup.php?waiting=1');
    } else {
        $error = 'Imeshindwa kuanzisha malipo. Jaribu tena.';
    }
}

// Waiting for payment confirmation
$waiting = isset($_GET['waiting']);
?>
<!DOCTYPE html>
<html lang="sw">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Ada ya Usanidi - KADILI NET</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<style>
body { background:linear-gradient(135deg,#f8f9fa,#e3f2fd); min-height:100vh; display:flex; align-items:center; font-family:'Segoe UI',sans-serif; }
.card { border:none; border-radius:20px; box-shadow:0 20px 60px rgba(0,123,255,.15); max-width:460px; }
.card-header-custom { background:linear-gradient(135deg,#007bff,#0056b3); border-radius:20px 20px 0 0; padding:25px; text-align:center; }
.spinner-ring { width:60px; height:60px; border:4px solid #e3f2fd; border-top:4px solid #007bff; border-radius:50%; animation:spin 1s linear infinite; margin:0 auto; }
@keyframes spin { to { transform:rotate(360deg); } }
</style>
</head>
<body>
<div class="container">
  <div class="row justify-content-center">
    <div class="col-12 col-md-6">
      <div class="card">
        <div class="card-header-custom">
          <img src="<?= SITE_LOGO ?>" style="width:55px" alt="KADILI NET">
          <h5 class="text-white fw-bold mt-2 mb-0">KADILI NET</h5>
          <small class="text-white-50">Ada ya Usanidi</small>
        </div>
        <div class="p-4">
          <?php if ($waiting): ?>
            <div class="text-center py-3">
              <div class="spinner-ring mb-4"></div>
              <h5 class="fw-bold text-primary">Inasubiri Malipo...</h5>
              <p class="text-muted small">Angalia simu yako (<strong><?= sanitize($reseller['phone']) ?></strong>) na thibitisha malipo ya <strong><?= formatTZS($setupAmount) ?></strong> kwenye akaunti yako ya M-Pesa/Airtel/Tigo.</p>
              <div class="alert alert-info small">Order ID: <strong><?= sanitize($_SESSION['setup_order_id'] ?? '') ?></strong></div>
              <a href="pay_setup.php?check=1" class="btn btn-primary"><i class="fas fa-sync me-2"></i>Angalia Hali</a>
              <br><small class="text-muted mt-2 d-block">Ukisha lipa, bonyeza kitufe hapo juu</small>
            </div>
          <?php elseif (isset($_GET['check'])): ?>
            <?php
            // Check if payment confirmed via callback
            $tx = DB::fetch(
                "SELECT * FROM transactions WHERE reseller_id=? AND type='setup_fee' AND payment_status='completed' ORDER BY id DESC LIMIT 1",
                [$resellerId]
            );
            if ($tx) {
                DB::query("UPDATE resellers SET status='active', setup_fee_paid=1, subscription_expires=DATE_ADD(NOW(), INTERVAL 1 MONTH) WHERE id=?", [$resellerId]);
                unset($_SESSION['pending_setup_reseller_id'], $_SESSION['setup_order_id']);
                flash('success', 'Malipo yamekamilika! Akaunti yako imefunguliwa.');
                redirect(SITE_URL . '/reseller/login.php');
            }
            ?>
            <div class="text-center py-3">
              <i class="fas fa-clock text-warning" style="font-size:40px"></i>
              <h6 class="mt-3 fw-bold">Malipo Bado Hayajathibitishwa</h6>
              <p class="text-muted small">Subiri dakika 1-2 kisha jaribu tena.</p>
              <a href="pay_setup.php?waiting=1" class="btn btn-warning btn-sm">Rudi Kusubiri</a>
            </div>
          <?php else: ?>
            <h6 class="fw-bold text-primary mb-3"><i class="fas fa-credit-card me-2"></i>Lipa Ada ya Usanidi</h6>
            <div class="alert alert-warning small rounded-3 mb-4">
              <strong><?= sanitize($reseller['name']) ?></strong>, karibu KADILI NET!<br>
              Ili kukamilisha usanidi, lipa ada ya mara moja ya <strong><?= formatTZS($setupAmount) ?></strong>
            </div>
            <?php if (!empty($error)): ?>
              <div class="alert alert-danger small"><?= $error ?></div>
            <?php endif; ?>
            <form method="POST">
              <div class="mb-3">
                <label class="form-label small fw-semibold">Nambari ya Simu ya Kulipa</label>
                <input type="tel" name="phone" class="form-control" value="<?= sanitize($reseller['phone']) ?>" required>
                <div class="form-text">Nambari itakayopokea ombi la malipo (STK Push)</div>
              </div>
              <div class="d-flex gap-2 justify-content-center mb-3">
                <img src="https://i.ibb.co/5Xmzv2kq/M-pesa-logo-removebg-preview.webp" style="height:30px" alt="M-Pesa">
                <img src="https://i.ibb.co/zVJrmYn1/images-removebg-preview.webp" style="height:30px" alt="Airtel">
                <img src="https://i.ibb.co/FLQ2MVxQ/mixx-logo-removebg-preview.webp" style="height:30px" alt="Tigo">
                <img src="https://i.ibb.co/S4mp6TbX/applications-system-removebg-preview.webp" style="height:30px" alt="Halo">
              </div>
              <button type="submit" class="btn btn-primary w-100 fw-bold">
                <i class="fas fa-mobile-alt me-2"></i>Lipa <?= formatTZS($setupAmount) ?> Sasa
              </button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<?php if ($waiting): ?>
<script>setTimeout(() => location.href='pay_setup.php?check=1', 30000);</script>
<?php endif; ?>
</body>
</html>
