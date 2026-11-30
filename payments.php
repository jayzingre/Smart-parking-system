<?php
session_start();
require_once 'config/database.php';
if(!isset($_SESSION['user_id'])){header('Location: index.html');exit;}
$userId=(int)$_SESSION['user_id']; $message=''; $messageType='success';

/* Payments use a clean project-owned table so older XAMPP schemas cannot break checkout. */
if(!$conn){
  http_response_code(500);
  die('<!doctype html><html><body style="font-family:Arial;padding:40px"><h2>SmartPark database unavailable</h2><p>Start MySQL in XAMPP and refresh this page.</p></body></html>');
}
$paymentTable='smartpark_payments';
$conn->query("CREATE TABLE IF NOT EXISTS {$paymentTable} (id INT AUTO_INCREMENT PRIMARY KEY, booking_id INT NOT NULL, user_id INT NOT NULL, method VARCHAR(20) NOT NULL DEFAULT 'cash', amount DECIMAL(10,2) NOT NULL DEFAULT 0, status VARCHAR(20) NOT NULL DEFAULT 'pending', transaction_id VARCHAR(80) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_sp_booking (booking_id), INDEX idx_sp_user (user_id)) ENGINE=InnoDB");

$bookingId=(int)($_GET['booking_id']??$_POST['booking_id']??0);
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['pay_now'])){
  $method=strtolower(trim($_POST['method']??'')); $bookingId=(int)($_POST['booking_id']??0);
  if(!in_array($method,['upi','card','cash'],true)){$message='Please select a payment method.';$messageType='error';}
  else{
    $q=$conn->prepare("SELECT b.id,b.amount,b.status,p.slot_number,l.name location_name FROM bookings b JOIN parking_slots p ON p.id=b.slot_id LEFT JOIN locations l ON l.id=p.location_id WHERE b.id=? AND b.user_id=? LIMIT 1");
    $booking=null;
    if($q){$q->bind_param('ii',$bookingId,$userId);$q->execute();$booking=$q->get_result()->fetch_assoc();$q->close();}
    if(!$booking){$message='Booking not found.';$messageType='error';}
    else{
      $amount=(float)$booking['amount']; $status='paid'; $txn='SP'.date('ymdHis').str_pad((string)$bookingId,5,'0',STR_PAD_LEFT).random_int(10,99);
      /* Cash is intentionally marked paid for this demo. Keep the booking itself confirmed. */
      $ok=false;
      /* Update an existing payment first; otherwise insert. No UNIQUE constraint is required. */
      $findPay=$conn->prepare("SELECT id FROM {$paymentTable} WHERE booking_id=? AND user_id=? LIMIT 1");
      $existingPay=0;
      if($findPay){
        $findPay->bind_param('ii',$bookingId,$userId);
        $findPay->execute();
        $pr=$findPay->get_result()->fetch_assoc();
        $existingPay=(int)($pr['id']??0);
        $findPay->close();
      }
      if($existingPay>0){
        $upd=$conn->prepare("UPDATE {$paymentTable} SET method=?,amount=?,status='paid',transaction_id=? WHERE id=? AND booking_id=? AND user_id=?");
        if($upd){
          $upd->bind_param('sdsiii',$method,$amount,$txn,$existingPay,$bookingId,$userId);
          $ok=$upd->execute();
          $upd->close();
        }
      }else{
        $ins=$conn->prepare("INSERT INTO {$paymentTable} (booking_id,user_id,method,amount,status,transaction_id) VALUES (?,?,?,?,?,?)");
        if($ins){
          $ins->bind_param('iisdss',$bookingId,$userId,$method,$amount,$status,$txn);
          $ok=$ins->execute();
          $ins->close();
        }
      }
      if($ok){
        $message=$method==='cash'?'✓ Cash payment marked as DONE. Your booking is paid.':'✓ Payment successful! Your booking is paid.';
      }else{
        $dbError=$conn->error;
        $message='Payment could not be processed. Please make sure MySQL is running and try again.';
        $messageType='error';
      }
    }
  }
}

$booking=null;$payment=null;
if($bookingId){
  $q=$conn->prepare("SELECT b.id,b.booking_date,b.start_time,b.end_time,b.amount,b.status,p.slot_number,p.slot_type,l.name location_name,l.address,v.vehicle_number FROM bookings b JOIN parking_slots p ON p.id=b.slot_id LEFT JOIN locations l ON l.id=p.location_id LEFT JOIN vehicles v ON v.id=b.vehicle_id WHERE b.id=? AND b.user_id=? LIMIT 1");
  if($q){$q->bind_param('ii',$bookingId,$userId);$q->execute();$booking=$q->get_result()->fetch_assoc();$q->close();}
  if($booking){$q2=$conn->prepare("SELECT method,amount,status,transaction_id,created_at FROM {$paymentTable} WHERE booking_id=? AND user_id=? LIMIT 1");if($q2){$q2->bind_param('ii',$bookingId,$userId);$q2->execute();$payment=$q2->get_result()->fetch_assoc();$q2->close();}}
}
$history=$conn->query("SELECT py.id,py.booking_id,py.method,py.amount,py.status,py.transaction_id,py.created_at,p.slot_number,l.name location_name FROM {$paymentTable} py JOIN bookings b ON b.id=py.booking_id JOIN parking_slots p ON p.id=b.slot_id LEFT JOIN locations l ON l.id=p.location_id WHERE py.user_id=".$userId." ORDER BY py.id DESC");
$u=$conn->prepare('SELECT name,role FROM users WHERE id=? LIMIT 1');$userName='User';$userRole='user';if($u){$u->bind_param('i',$userId);$u->execute();$usr=$u->get_result()->fetch_assoc();$u->close();$userName=$usr['name']??'User';$userRole=strtolower($usr['role']??'user');}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Payments | SmartPark</title><link rel="stylesheet" href="css/app.css"><style>
.payment-grid{display:grid;grid-template-columns:1fr 1fr;gap:18px}.payment-card{padding:24px}.payment-methods{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin:15px 0}.payment-method{border:1px solid var(--line);border-radius:15px;padding:16px;background:#fbfdfb;cursor:pointer;display:block}.payment-method input{accent-color:#2f7952;margin-right:7px}.payment-method strong{display:block;margin-top:9px}.payment-method small{color:var(--muted);font-size:10px}.payment-method:has(input:checked){border-color:#79b98b;background:#eff9f1;box-shadow:0 0 0 3px rgba(90,170,111,.1)}.pay-summary{padding:16px;border-radius:16px;background:#f4faf5;border:1px solid #cfe4d3}.pay-line{display:flex;justify-content:space-between;padding:6px 0;font-size:12px}.pay-total{border-top:1px solid #dbe9de;margin-top:8px;padding-top:12px;font-size:18px;font-weight:900}.payment-history{margin-top:20px}.payment-row{display:grid;grid-template-columns:1fr 1fr 1fr 1fr 1fr auto;gap:12px;align-items:center;padding:17px 19px;border:1px solid var(--line);border-radius:17px;background:#fff}.payment-label{display:block;color:#8a948f;font-size:9px;text-transform:uppercase;letter-spacing:.8px;font-weight:800;margin-bottom:4px}.payment-value{font-size:12px;font-weight:700}.payment-status{display:inline-flex;padding:5px 9px;border-radius:20px;font-size:10px;font-weight:800;text-transform:capitalize;background:#edf8ef;color:#3d8556}.payment-status.pending{background:#fff6e8;color:#9a6b24}.payment-status.failed{background:#fff0f1;color:#ad4c58}.method-icon{font-size:21px}.pay-note{margin-top:10px;color:var(--muted);font-size:11px}.pay-success{padding:15px;border-radius:14px;background:#eef9f0;border:1px solid #cde4d2;color:#317247;margin-bottom:15px}.pay-error{padding:15px;border-radius:14px;background:#fff3f4;border:1px solid #efd0d4;color:#ae4b58;margin-bottom:15px}@media(max-width:900px){.payment-grid{grid-template-columns:1fr}.payment-methods{grid-template-columns:1fr}.payment-row{grid-template-columns:1fr 1fr}}
</style></head><body>
<aside class="sidebar page-sidebar"><a href="dashboard.php" class="brand"><span class="brand-mark">P</span><span class="brand-name">smart<span>park.</span></span></a><nav class="nav-menu"><div class="nav-section">MAIN</div><a href="dashboard.php" class="nav-item">⌂ <span>Dashboard</span></a><a href="find-parking.php" class="nav-item">⌖ <span>Find Parking</span></a><a href="book-slot.php" class="nav-item">▣ <span>Book a Slot</span></a><div class="nav-section">MY PARKING</div><a href="my-bookings.php" class="nav-item">◷ <span>My Bookings</span></a><a href="parking-history.php" class="nav-item">↻ <span>Parking History</span></a><a href="payments.php" class="nav-item active">₹ <span>Payments</span></a><a href="my-vehicles.php" class="nav-item">▱ <span>My Vehicles</span></a><div class="nav-section">ACCOUNT</div><a href="profile.php" class="nav-item">○ <span>My Profile</span></a><a href="help-support.php" class="nav-item">? <span>Help &amp; Support</span></a><?php if($userRole==='admin'):?><div class="nav-section">ADMINISTRATION</div><a href="admin-dashboard.php" class="nav-item">▦ <span>Admin Panel</span></a><?php endif;?><a href="logout.php" class="nav-item logout">↪ <span>Logout</span></a></nav></aside>
<header class="page-topbar"><div><div class="eyebrow">SMARTPARK</div><h1>Payments</h1><p>Pay for your parking booking and view your payment history.</p></div><div class="profile profile-clear"><div class="avatar avatar-clear"><?php echo strtoupper(substr($userName,0,1));?></div><div><div class="profile-name"><?php echo htmlspecialchars($userName);?></div><div class="profile-role"><?php echo ucfirst($userRole);?> account</div></div></div></header>
<main class="container page-shell"><div class="page-visual payments-visual" aria-hidden="true"></div><?php if($message):?><div class="<?php echo $messageType==='error'?'pay-error':'pay-success';?>"><?php echo htmlspecialchars($message);?></div><?php endif;?>
<?php if($booking):?><section class="payment-grid"><div class="panel payment-card"><div class="eyebrow">SECURE PAYMENT</div><h2 style="margin:4px 0 6px">Complete your parking payment</h2><p class="helper" style="margin:0">Booking #SP-<?php echo (int)$booking['id'];?> · <?php echo htmlspecialchars($booking['location_name']??'Parking');?> · Slot <?php echo htmlspecialchars($booking['slot_number']);?></p><div class="pay-summary" style="margin-top:18px"><div class="pay-line"><span>Parking slot</span><b><?php echo htmlspecialchars($booking['slot_number']);?></b></div><div class="pay-line"><span>Vehicle</span><b><?php echo htmlspecialchars($booking['vehicle_number']??'—');?></b></div><div class="pay-line"><span>Date &amp; time</span><b><?php echo htmlspecialchars($booking['booking_date']);?> · <?php echo htmlspecialchars(substr($booking['start_time'],0,5));?>–<?php echo htmlspecialchars(substr($booking['end_time'],0,5));?></b></div><div class="pay-line pay-total"><span>Amount</span><b>₹<?php echo number_format((float)$booking['amount'],2);?></b></div></div>
<?php if(!$payment || $payment['status']!=='paid'):?><form method="post" id="paymentForm"><input type="hidden" name="booking_id" value="<?php echo (int)$booking['id'];?>"><div class="payment-methods"><label class="payment-method"><input type="radio" name="method" value="upi" checked><span class="method-icon">📱</span><strong>UPI</strong><small>Google Pay, PhonePe, Paytm</small></label><label class="payment-method"><input type="radio" name="method" value="card"><span class="method-icon">💳</span><strong>Card</strong><small>Credit or debit card</small></label><label class="payment-method"><input type="radio" name="method" value="cash"><span class="method-icon">💵</span><strong>Cash</strong><small>Pay at parking counter</small></label></div><button class="confirm-button" name="pay_now" value="1" type="submit">Pay ₹<?php echo number_format((float)$booking['amount'],2);?> →</button><div class="pay-note">Demo payment flow: no real card/UPI credentials are collected or stored.</div></form><?php else:?><div class="pay-success" style="margin-top:15px">✓ Payment completed successfully. Transaction: <b><?php echo htmlspecialchars($payment['transaction_id']??'—');?></b></div><?php endif;?></div><div class="panel payment-card"><div class="eyebrow">PAYMENT OPTIONS</div><h2 style="margin:4px 0 15px">Choose how you want to pay</h2><div class="pay-line"><span>UPI</span><b>Instant</b></div><div class="pay-line"><span>Card</span><b>Instant</b></div><div class="pay-line"><span>Cash</span><b>Pay at counter</b></div><p class="pay-note">UPI and Card record a successful demo transaction. Cash payment is recorded as completed for this demo.</p><a class="primary" style="display:inline-block;margin-top:18px" href="my-bookings.php">View My Booking →</a></div></section><?php elseif($bookingId):?><div class="empty">This booking was not found.</div><?php endif;?>
<section class="panel payment-card payment-history"><div class="eyebrow">PAYMENT HISTORY</div><h2 style="margin:4px 0 15px">Your payments</h2><?php if(!$history || $history->num_rows===0):?><div class="empty">No payment history yet. Your payment records will appear here after a booking.</div><?php else:?><div class="booking-list"><?php while($r=$history->fetch_assoc()):?><article class="payment-row"><div><span class="payment-label">Booking</span><span class="payment-value">#SP-<?php echo (int)$r['booking_id'];?></span></div><div><span class="payment-label">Parking</span><span class="payment-value"><?php echo htmlspecialchars($r['location_name']??'Parking');?></span></div><div><span class="payment-label">Method</span><span class="payment-value"><?php echo strtoupper(htmlspecialchars($r['method']));?></span></div><div><span class="payment-label">Amount</span><span class="payment-value">₹<?php echo number_format((float)$r['amount'],2);?></span></div><div><span class="payment-label">Status</span><span class="payment-status <?php echo htmlspecialchars($r['status']);?>"><?php echo htmlspecialchars($r['status']);?></span></div><div><span class="payment-label">Date</span><span class="payment-value"><?php echo htmlspecialchars(date('d M Y',strtotime($r['created_at'])));?></span></div></article><?php endwhile;?></div><?php endif;?></section></main><?php include __DIR__.'/partials/assistant.php';?></body></html>