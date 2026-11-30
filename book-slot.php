<?php
session_start(); require_once 'config/database.php';
if(!isset($_SESSION['user_id'])){header('Location: index.html');exit;}
$userId=(int)$_SESSION['user_id'];$message='';$type='success';$confirmation=null;
$placeName=trim($_GET['place_name']??'');$placeLat=isset($_GET['place_lat'])?(float)$_GET['place_lat']:null;$placeLon=isset($_GET['place_lon'])?(float)$_GET['place_lon']:null;$placeLabel=trim($_GET['place_label']??'Place');$placeAddress=trim($_GET['place_address']??'');
$locationId=(int)($_GET['location_id']??$_POST['location_id']??0);$selectedId=(int)($_POST['slot_id']??0);

// A real map place is the user's destination. For booking, automatically pick
// the nearest registered SmartPark parking facility, while keeping the
// destination visible on this page. Slot availability still comes from MySQL.
if($_SERVER['REQUEST_METHOD']!=='POST' && !$locationId && $placeName!=='' && $placeLat!==null && $placeLon!==null){
 $nearestId=0;$nearestDistance=INF;
 $nq=$conn->query('SELECT id,latitude,longitude FROM locations WHERE latitude IS NOT NULL AND longitude IS NOT NULL');
 if($nq){while($nr=$nq->fetch_assoc()){
   $lat1=deg2rad($placeLat);$lat2=deg2rad((float)$nr['latitude']);$dlat=$lat2-$lat1;$dlon=deg2rad((float)$nr['longitude'])-deg2rad($placeLon);
   $a=sin($dlat/2)**2+cos($lat1)*cos($lat2)*sin($dlon/2)**2;$d=6371*2*asin(min(1,sqrt($a)));
   if($d<=5 && $d<$nearestDistance){$nearestDistance=$d;$nearestId=(int)$nr['id'];}
 }}
 if($nearestId) $locationId=$nearestId;
}
// Auto-create the supported slot categories for this SmartPark facility.
// This runs silently on the booking page so an older database never leaves
// Bike/Scooter/Cycle/EV users with an empty slot grid.
if($locationId>0){
 $slotSeed=[
  ['bike','B',30,4],['scooter','C',30,4],['cycle','D',20,3],
  ['ev','E',60,3],['other','F',50,2]
 ];
 foreach($slotSeed as $ss){
  [$stype,$prefix,$price,$want]=$ss;
  $cq=$conn->prepare("SELECT COUNT(*) n FROM parking_slots WHERE location_id=? AND LOWER(slot_type)=LOWER(?)");
  if($cq){
   $cq->bind_param('is',$locationId,$stype);$cq->execute();
   $cnt=(int)($cq->get_result()->fetch_assoc()['n']??0);$cq->close();
   if($cnt<$want){
    $iq=$conn->prepare("INSERT IGNORE INTO parking_slots(location_id,slot_number,slot_type,status,price_per_hour) VALUES(?,?,?,'available',?)");
    if($iq){
     for($i=$cnt+1;$i<=$want;$i++){
      $sn=$prefix.str_pad($i,2,'0',STR_PAD_LEFT);$iq->bind_param('issd',$locationId,$sn,$stype,$price);$iq->execute();
     }
     $iq->close();
    }
   }
  }
 }
 // Repair old seeded rows that were accidentally created with a zero price.
 $conn->query("UPDATE parking_slots SET price_per_hour=CASE WHEN LOWER(slot_type) IN ('bike','scooter') THEN 30 WHEN LOWER(slot_type)='cycle' THEN 20 WHEN LOWER(slot_type)='ev' THEN 60 ELSE 50 END WHERE location_id=".(int)$locationId." AND price_per_hour<=0");
}
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['book_now'])){
 $vehicleId=(int)($_POST['vehicle_id']??0);$postedVehicleNumber=strtoupper(trim($_POST['vehicle_number']??''));$postedVehicleType=strtolower(trim($_POST['vehicle_type']??''));$date=trim($_POST['booking_date']??'');$start=trim($_POST['start_time']??'');$end=trim($_POST['end_time']??'');
 if(!$locationId||!$selectedId||!$date||!$start||!$end){$message='Please complete parking, slot, vehicle, date and time details.';$type='error';}
 elseif($date<date('Y-m-d')){$message='Please choose today or a future date.';$type='error';}
 elseif($end<=$start){$message='End time must be after start time.';$type='error';}
 else{
  $conn->begin_transaction();
  try{
   $vehicle=null;
   if($vehicleId>0){$v=$conn->prepare('SELECT id,vehicle_number,vehicle_type FROM vehicles WHERE id=? AND user_id=? LIMIT 1');$v->bind_param('ii',$vehicleId,$userId);$v->execute();$vehicle=$v->get_result()->fetch_assoc();if(!$vehicle)throw new Exception('Selected vehicle is invalid.');}
   else {
    if($postedVehicleType===''||!preg_match('/^[a-z0-9_ -]{2,30}$/i',$postedVehicleType))throw new Exception('Please select a valid vehicle type.');
    if($postedVehicleNumber===''||!preg_match('/^[A-Z0-9][A-Z0-9 -]{2,29}$/',$postedVehicleNumber))throw new Exception('Please enter a valid vehicle number.');
    $findV=$conn->prepare('SELECT id,vehicle_number,vehicle_type FROM vehicles WHERE user_id=? AND UPPER(vehicle_number)=UPPER(?) LIMIT 1');$findV->bind_param('is',$userId,$postedVehicleNumber);$findV->execute();$vehicle=$findV->get_result()->fetch_assoc();
    if(!$vehicle){$addV=$conn->prepare('INSERT INTO vehicles(user_id,vehicle_number,vehicle_type) VALUES(?,?,?)');$addV->bind_param('iss',$userId,$postedVehicleNumber,$postedVehicleType);$addV->execute();$vehicleId=$conn->insert_id;$vehicle=['id'=>$vehicleId,'vehicle_number'=>$postedVehicleNumber,'vehicle_type'=>$postedVehicleType];}
    else $vehicleId=(int)$vehicle['id'];
   }
   $s=$conn->prepare('SELECT p.id,p.slot_number,p.slot_type,p.status,p.price_per_hour,l.name,l.address FROM parking_slots p JOIN locations l ON l.id=p.location_id WHERE p.id=? AND p.location_id=? LIMIT 1');$s->bind_param('ii',$selectedId,$locationId);$s->execute();$slot=$s->get_result()->fetch_assoc();if(!$slot||$slot['status']!=='available')throw new Exception('That parking slot is not available.');
   if($slot['slot_type']!=='all' && strtolower($slot['slot_type'])!==strtolower($vehicle['vehicle_type']))throw new Exception('This slot is not compatible with your vehicle type.');
   $c=$conn->prepare("SELECT id FROM bookings WHERE slot_id=? AND booking_date=? AND status IN ('confirmed','booked','pending') AND start_time < ? AND end_time > ? LIMIT 1");$c->bind_param('isss',$selectedId,$date,$end,$start);$c->execute();if($c->get_result()->num_rows)throw new Exception('This slot is already booked for the selected time. Please choose another slot.');
   $a=new DateTime($date.' '.$start);$b=new DateTime($date.' '.$end);$hours=max(1,(int)ceil(($b->getTimestamp()-$a->getTimestamp())/3600));$rate=(float)$slot['price_per_hour'];if($rate<=0){$stype=strtolower((string)$slot['slot_type']);$rate=($stype==='bike'||$stype==='scooter')?30:(($stype==='ev')?60:50);}$amount=$hours*$rate;
   $ins=$conn->prepare("INSERT INTO bookings(user_id,slot_id,vehicle_id,booking_date,start_time,end_time,amount,status) VALUES(?,?,?,?,?,?,?,'confirmed')");$ins->bind_param('iiisssd',$userId,$selectedId,$vehicleId,$date,$start,$end,$amount);$ins->execute();$bookingId=$conn->insert_id;$conn->commit();
   $confirmation=['id'=>$bookingId,'parking'=>$slot['name'],'address'=>$slot['address'],'slot'=>$slot['slot_number'],'vehicle'=>$vehicle['vehicle_number'],'vehicle_type'=>$vehicle['vehicle_type'],'date'=>$date,'start'=>$start,'end'=>$end,'amount'=>$amount];$selectedId=0; header('Location: payments.php?booking_id='.(int)$bookingId); exit;
  }catch(Exception $e){$conn->rollback();$message=$e->getMessage();$type='error';}
 }
}
$locations=[];$lr=$conn->query('SELECT id,name,address,latitude,longitude FROM locations WHERE latitude IS NOT NULL AND longitude IS NOT NULL ORDER BY name');if($lr)while($r=$lr->fetch_assoc())$locations[]=$r;
$nearbyFacilities=[];
if($placeLat!==null && $placeLon!==null && $locations){
 foreach($locations as $lf){
  $lat1=deg2rad($placeLat);$lat2=deg2rad((float)$lf['latitude']);$dlat=$lat2-$lat1;$dlon=deg2rad((float)$lf['longitude'])-deg2rad($placeLon);
  $aa=sin($dlat/2)**2+cos($lat1)*cos($lat2)*sin($dlon/2)**2;$dist=6371*2*asin(min(1,sqrt($aa)));
  $lf['distance_km']=$dist;$nearbyFacilities[]=$lf;
 }
 usort($nearbyFacilities,fn($a,$b)=>$a['distance_km']<=>$b['distance_km']);
 $nearbyFacilities=array_slice($nearbyFacilities,0,3);
}
foreach($nearbyFacilities as &$nf){$sid=(int)$nf['id'];$sq=$conn->query("SELECT COUNT(*) total,SUM(status='available') available FROM parking_slots WHERE location_id={$sid}");$st=$sq?$sq->fetch_assoc():[];$nf['total_slots']=(int)($st['total']??0);$nf['available_slots']=(int)($st['available']??0);} unset($nf);
$vehicles=[];$vq=$conn->prepare('SELECT id,vehicle_number,vehicle_type FROM vehicles WHERE user_id=? ORDER BY id DESC');$vq->bind_param('i',$userId);$vq->execute();$vr=$vq->get_result();while($r=$vr->fetch_assoc())$vehicles[]=$r;
$u=$conn->prepare('SELECT name,role FROM users WHERE id=? LIMIT 1');$u->bind_param('i',$userId);$u->execute();$usr=$u->get_result()->fetch_assoc();$name=$usr['name']??'User';$role=strtolower($usr['role']??'user');$initial=strtoupper(substr(trim($name),0,1))?:'U';
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Book a Slot | smartpark.</title><link rel="stylesheet" href="css/app.css"><style>.slot-grid.dynamic{grid-template-columns:repeat(3,minmax(0,1fr))}.slot-card.selected{outline:3px solid #78b98b;transform:translateY(-2px)}.slot-card.incompatible{opacity:.48}.slot-card.type-hidden{display:none!important}.summary-box{margin-top:15px;padding:16px;border-radius:16px;background:#f4faf5;border:1px solid #cfe4d3}.summary-line{display:flex;justify-content:space-between;padding:6px 0;font-size:12px}.total-line{font-size:17px;font-weight:900;border-top:1px solid #dbe9de;margin-top:8px;padding-top:12px}.confirmation{padding:24px;border-radius:20px;background:linear-gradient(135deg,#eefaf0,#fff);border:1px solid #c9e3ce;margin-bottom:18px}.confirmation h2{margin:0 0 8px}.booking-id{font-weight:900;color:#2f7952}.no-vehicles{padding:13px;border-radius:13px;background:#fff7ed;border:1px solid #f1d9b5;color:#805c2c;font-size:12px}.quick-link{font-size:11px;color:#2e875b;font-weight:800}.helper{font-size:11px;color:var(--muted);margin-top:5px}.destination-card{display:flex;align-items:center;gap:11px;padding:12px 14px;border:1px solid #cfe4d3;background:#f5fbf6;border-radius:14px;margin-bottom:12px}.destination-card>span{font-size:22px}.destination-card small{display:block;font-size:9px;letter-spacing:1px;font-weight:900;color:#4c8b63}.destination-card b{display:block;font-size:13px;margin-top:2px}.destination-card div div{font-size:10px;color:var(--muted);margin-top:3px}

.destination-next-card{display:flex;align-items:center;gap:12px;text-align:left;padding:13px 15px;border:1px solid #dce9df;background:#fff;border-radius:14px;margin:2px 0 14px;width:100%;box-sizing:border-box}.destination-next-icon{width:38px;height:38px;border-radius:11px;background:#edf8ef;display:grid;place-items:center;font-size:18px;flex:0 0 auto}.destination-next-card b{display:block;font-size:12px;color:#24372c}.destination-next-card small{display:block;margin-top:3px;color:var(--muted);font-size:10px;line-height:1.45}.compact-actions{grid-template-columns:repeat(2,1fr);margin-bottom:18px}.no-parking-state{padding:34px 28px 30px;border:1px solid #dbe8df;border-radius:20px;background:linear-gradient(145deg,#f8fcf9,#fff);text-align:center;min-height:300px;display:flex;flex-direction:column;align-items:center;justify-content:center;box-sizing:border-box}.no-parking-icon{width:58px;height:58px;border-radius:18px;background:#eaf7ed;display:grid;place-items:center;font-size:27px;margin-bottom:14px;box-shadow:0 8px 20px rgba(52,112,76,.08)}.no-parking-state .eyebrow{margin-bottom:6px}.no-parking-state h2{margin:0;font-size:22px;color:#183025}.no-parking-state p{max-width:610px;margin:8px auto 18px;color:var(--muted);font-size:13px;line-height:1.65}.next-actions{width:100%;display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin:4px 0 20px;text-align:left}.next-action{display:flex;gap:10px;align-items:flex-start;padding:12px;border:1px solid #e1ebe4;background:#fff;border-radius:13px}.next-action>span{font-size:10px;font-weight:900;color:#4b9365;background:#edf8ef;border-radius:8px;padding:5px 6px}.next-action b{display:block;font-size:11px;color:#26382e}.next-action small{display:block;margin-top:3px;color:var(--muted);font-size:9px;line-height:1.4}.state-primary{display:inline-flex;align-items:center;justify-content:center;padding:11px 18px;border-radius:11px;background:#153d2e;color:#fff;text-decoration:none;font-size:11px;font-weight:900;box-shadow:0 8px 18px rgba(21,61,46,.12)}.state-primary:hover{transform:translateY(-1px)}
@media(max-width:700px){.next-actions{grid-template-columns:1fr}.no-parking-state{padding:28px 18px}}
@media(max-width:900px){.slot-grid.dynamic{grid-template-columns:repeat(2,1fr)}}@media(max-width:430px){.slot-grid.dynamic{grid-template-columns:1fr}}
.clean-book-title{margin-bottom:18px}.parking-summary{padding:18px 20px;border:1px solid #d7e7dc;background:#fbfdfb;border-radius:18px;margin-bottom:20px}.parking-summary-top{display:flex;justify-content:space-between;gap:20px;align-items:center}.parking-summary-name{font-size:18px;font-weight:800}.parking-summary-address{font-size:12px;color:var(--muted);margin-top:4px}.parking-stats{display:flex;gap:12px;flex-wrap:wrap;margin-top:13px}.parking-stat{padding:8px 12px;border-radius:11px;background:#edf8ef;color:#328052;font-size:11px;font-weight:800}.parking-stat.full{background:#fff1f2;color:#c4505a}.parking-stat.total{background:#f1f4f2;color:#68756e}.availability-title{font-size:19px;margin:0 0 5px}.clean-form-title{font-size:19px;margin:0 0 16px}.book-section{margin-top:22px;padding-top:22px;border-top:1px solid #e7ede9}.book-section:first-child{margin-top:0;padding-top:0;border-top:0}.slot-grid.dynamic{grid-template-columns:repeat(4,minmax(0,1fr))}.slot-card.selected{outline:3px solid #78b98b;transform:translateY(-2px)}@media(max-width:900px){.slot-grid.dynamic{grid-template-columns:repeat(3,1fr)}}@media(max-width:650px){.slot-grid.dynamic{grid-template-columns:repeat(2,1fr)}.parking-summary-top{align-items:flex-start;flex-direction:column}}
.nearby-facilities-section{margin-top:18px}.nearby-facilities{display:grid;gap:10px}.nearby-facility{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:14px;border:1px solid #dbe8df;border-radius:15px;background:#fff}.nearby-facility-name{font-size:13px;font-weight:800;color:#21372b}.nearby-facility-address{font-size:10px;color:var(--muted);margin-top:3px}.nearby-facility-meta{display:flex;gap:8px;flex-wrap:wrap;margin-top:7px}.nearby-facility-meta span{font-size:9px;padding:5px 7px;border-radius:8px;background:#f1f7f2;color:#4f6f5a;font-weight:800}.nearby-select{white-space:nowrap;flex:0 0 auto}.selected-location-state{padding:22px 22px 24px;min-height:320px}.selected-location-photo{width:100%;height:180px;object-fit:cover;border-radius:16px;margin-bottom:16px;background:#edf6ef;border:1px solid #dce8df}.selected-location-state h2{font-size:20px;margin:4px 0 5px}.selected-location-state p{max-width:620px;margin:6px auto 10px}.selected-location-address{display:inline-block;padding:7px 10px;border-radius:10px;background:#f2f8f3;color:#5f7167;font-size:10px;margin-bottom:14px}@media(max-width:650px){.selected-location-photo{height:155px}}
</style></head><body>
<aside class="sidebar"><a href="dashboard.php" class="brand"><span class="brand-mark">P</span><span class="brand-name">smart<span>park.</span></span></a><nav class="nav-menu"><div class="nav-section">MAIN</div><a class="nav-item" href="dashboard.php">⌂ <span>Dashboard</span></a><a class="nav-item" href="find-parking.php">⌖ <span>Find Parking</span></a><a class="nav-item active" href="book-slot.php">▣ <span>Book a Slot</span></a><div class="nav-section">MY PARKING</div><a class="nav-item" href="my-bookings.php">◷ <span>My Bookings</span></a><a class="nav-item" href="parking-history.php">↻ <span>Parking History</span></a><a class="nav-item" href="payments.php">₹ <span>Payments</span></a><a class="nav-item" href="my-vehicles.php">▱ <span>My Vehicles</span></a><div class="nav-section">ACCOUNT</div><a class="nav-item" href="profile.php">○ <span>My Profile</span></a><a class="nav-item" href="help-support.php">? <span>Help &amp; Support</span></a><?php if($role==='admin'):?><div class="nav-section">ADMINISTRATION</div><a class="nav-item" href="admin-dashboard.php">▦ <span>Admin Panel</span></a><?php endif;?><a class="nav-item logout" href="logout.php">↪ <span>Logout</span></a></nav></aside>
<header class="topbar"><div><div class="eyebrow">RESERVE</div><h1>Book a Parking Slot</h1><p class="welcome-text">Select your vehicle, date and time.</p></div><a href="profile.php" class="profile profile-link" aria-label="Open my profile"><div class="avatar"><?php echo $initial;?></div><div><div class="profile-name"><?php echo htmlspecialchars($name);?></div><div class="profile-role"><?php echo ucfirst($role);?> account</div></div></a></header>
<main class="main" style="padding-top:0">
<?php if($confirmation): ?><section class="confirmation"><div class="eyebrow">BOOKING CONFIRMED</div><h2>Parking reserved successfully ✓</h2><p>Your slot has been saved in My Bookings.</p><div class="summary-box"><div class="summary-line"><span>Booking ID</span><b class="booking-id">#SP-<?php echo (int)$confirmation['id'];?></b></div><div class="summary-line"><span>Parking</span><b><?php echo htmlspecialchars($confirmation['parking']);?></b></div><div class="summary-line"><span>Slot</span><b><?php echo htmlspecialchars($confirmation['slot']);?></b></div><div class="summary-line"><span>Vehicle</span><b><?php echo htmlspecialchars($confirmation['vehicle']);?></b></div><div class="summary-line"><span>Date</span><b><?php echo htmlspecialchars($confirmation['date']);?></b></div><div class="summary-line"><span>Time</span><b><?php echo htmlspecialchars(substr($confirmation['start'],0,5).' - '.substr($confirmation['end'],0,5));?></b></div><div class="summary-line total-line"><span>Total fee</span><b>₹<?php echo number_format($confirmation['amount'],2);?></b></div></div><a class="primary" style="display:inline-block;margin-top:15px" href="my-bookings.php">View My Booking →</a></section><?php endif; ?>
<?php if($message):?><div class="message <?php echo $type==='error'?'error':'';?>"><?php echo htmlspecialchars($message);?></div><?php endif;?>
<div class="parking-layout">
<section class="panel">
  <div class="book-section">
    <?php if($placeName): ?>
      <div class="destination-card"><span>📍</span><div><small>DESTINATION</small><b><?php echo htmlspecialchars($placeName);?></b><div><?php echo htmlspecialchars($placeAddress!==''?$placeAddress:(($placeLat!==null&&$placeLon!==null)?number_format($placeLat,5).', '.number_format($placeLon,5):'Selected place from Find Parking'));?></div></div></div>
    <?php endif; ?>
    <?php if($locationId): ?>
      <div class="eyebrow">PARKING LOCATION</div>
      <?php $selectedParking=null; foreach($locations as $l){ if((int)$l['id']===$locationId){$selectedParking=$l;break;} } ?>
      <div class="parking-summary">
        <div class="parking-summary-top"><div><div class="parking-summary-name">🅿️ <?php echo htmlspecialchars($selectedParking['name']??'SmartPark Parking');?></div><div class="parking-summary-address"><?php echo htmlspecialchars($selectedParking['address']??'Nearest registered SmartPark parking facility');?></div></div></div>
        <div class="parking-stats" id="parkingStats"><span class="parking-stat">Checking available spaces…</span></div>
      </div>
    <?php endif; ?>
    <?php if(!$locationId): ?>
      <div class="selected-location-state">
        <img id="selectedPlacePhoto" src="assets/parking-map.svg" alt="Selected location photo" class="selected-location-photo">
        <div class="eyebrow">SELECTED LOCATION</div>
        <h2><?php echo htmlspecialchars($placeName?:'Selected destination');?></h2>
        <p id="selectedPlaceDescription">Loading a short description for this destination…</p>
        <?php if($placeAddress!==''): ?><div class="selected-location-address">📍 <?php echo htmlspecialchars($placeAddress);?></div><?php endif; ?>
        <div class="selected-location-note">Choose a connected SmartPark facility below to see its live parking slots and rates.</div>
      </div>
      <?php if($nearbyFacilities): ?>
        <div class="book-section nearby-facilities-section">
          <div class="eyebrow">NEARBY SMARTPARK</div>
          <h2 class="availability-title">Parking options near this place</h2>
          <p class="helper" style="margin:0 0 12px">Live slots are available for these registered facilities.</p>
          <div class="nearby-facilities">
          <?php foreach($nearbyFacilities as $nf): ?>
            <article class="nearby-facility">
              <div class="nearby-facility-main">
                <div class="nearby-facility-name">🅿️ <?php echo htmlspecialchars($nf['name']);?></div>
                <div class="nearby-facility-address"><?php echo htmlspecialchars($nf['address']??'');?></div>
                <div class="nearby-facility-meta"><span><?php echo number_format($nf['distance_km'],1);?> km away</span><span>🟢 <?php echo (int)$nf['available_slots'];?> available</span><span><?php echo (int)$nf['total_slots'];?> total</span></div>
              </div>
              <a class="state-primary nearby-select" href="book-slot.php?location_id=<?php echo (int)$nf['id'];?>&place_name=<?php echo rawurlencode($placeName);?>&place_lat=<?php echo rawurlencode((string)$placeLat);?>&place_lon=<?php echo rawurlencode((string)$placeLon);?>&place_label=<?php echo rawurlencode($placeLabel);?>&place_address=<?php echo rawurlencode($placeAddress);?>">View slots →</a>
            </article>
          <?php endforeach; ?>
          </div>
        </div>
      <?php else: ?>
        <div class="book-section"><div class="empty">No connected SmartPark facilities are registered yet. An admin can add a parking location from the Admin Panel.</div></div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
  <?php if($locationId): ?>
  <div class="book-section">
    <h2 class="availability-title">Select your parking slot</h2>
    <div class="slot-grid dynamic" id="slotGrid"><div class="empty">No slots to display yet.</div></div>
  </div>
  <?php endif; ?>
</section>
<section class="panel booking-form">
  <div class="book-section">
    <h2 class="clean-form-title">Your booking details</h2>
    <form method="post" id="bookingForm">
      <input type="hidden" name="location_id" id="locationHidden" value="<?php echo $locationId;?>"><input type="hidden" name="slot_id" id="slotId" value="<?php echo $selectedId;?>">
      <div class="form-group"><label>Your vehicle</label><select name="vehicle_id" id="vehicleId" required><option value="">Select a saved vehicle</option><?php foreach($vehicles as $v):?><option value="<?php echo (int)$v['id'];?>" data-type="<?php echo htmlspecialchars(strtolower($v['vehicle_type']));?>"><?php echo htmlspecialchars(strtoupper($v['vehicle_number']).' · '.ucfirst($v['vehicle_type']));?></option><?php endforeach;?><option value="0" data-new="1">＋ Enter a new vehicle</option></select><div class="helper">You can select a saved vehicle or enter a new one below.</div></div>
      <div class="form-group"><label>Vehicle type</label><select id="vehicleType" name="vehicle_type" required><option value="">Select type</option><option value="cycle">Cycle</option><option value="bike">Bike</option><option value="scooter">Scooter</option><option value="car">Car</option><option value="ev">EV</option><option value="other">Other</option></select></div>
      <div class="form-group"><label>Vehicle number</label><input id="vehicleNumber" name="vehicle_number" type="text" maxlength="30" autocomplete="off" placeholder="e.g. MH31AB1234" required></div>
      <div class="form-group"><label>Date</label><input id="bookingDate" type="date" name="booking_date" min="<?php echo date('Y-m-d');?>" required></div>
      <div class="form-group"><label>Start time</label><input id="startTime" type="time" name="start_time" required></div>
      <div class="form-group"><label>End time</label><input id="endTime" type="time" name="end_time" required></div>
      <div class="summary-box"><div class="summary-line"><span>Selected slot</span><b id="sumSlot">—</b></div><div class="summary-line"><span>Rate</span><b id="sumRate">₹0/hour</b></div><div class="summary-line"><span>Duration</span><b id="sumHours">—</b></div><div class="summary-line total-line"><span>Total fee</span><b id="sumTotal">₹0</b></div></div>
      <button class="confirm-button" name="book_now" value="1" type="submit" <?php echo !$locationId?'disabled':'';?>>Confirm booking →</button>
    </form>
  </div>
</section></div></main>
<script>
const locationId=document.getElementById('locationHidden'), locationHidden=document.getElementById('locationHidden'), vehicleId=document.getElementById('vehicleId'), vehicleType=document.getElementById('vehicleType'), vehicleNumber=document.getElementById('vehicleNumber'), dateEl=document.getElementById('bookingDate'), startEl=document.getElementById('startTime'), endEl=document.getElementById('endTime'), slotId=document.getElementById('slotId'), grid=document.getElementById('slotGrid');
let slots=[]; let loading=false;
function esc(s){return String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));}
function typeMatches(slot){const t=(vehicleType?.value||'').toLowerCase();const st=String(slot.slot_type||'').toLowerCase();return !t||st==='all'||st===t;}
function renderSlots(){
  if(!grid)return;
  if(!locationId.value){grid.innerHTML='<div class="empty">No parking location selected.</div>';return;}
  if(endEl.value&&startEl.value&&endEl.value<=startEl.value){grid.innerHTML='<div class="empty">End time must be after start time.</div>';return;}
  if(!slots.length){grid.innerHTML='<div class="empty">No parking slots are registered at this facility yet.</div>';return;}
  grid.innerHTML=slots.map(s=>{
    const compatible=typeMatches(s), selectable=!!s.available&&compatible;
    const state=!s.available?'Unavailable':(!compatible?'For '+String(s.slot_type||'ALL').toUpperCase():'Available');
    return `<div class="slot-card ${s.available?'':'busy'} ${compatible?'':'incompatible'}" data-id="${esc(s.id)}" data-type="${esc(s.slot_type||'all')}"><span class="slot-number">${esc(s.slot_number)}</span><span class="slot-type">${esc(s.slot_type||'all')}</span><span class="slot-price">₹${Number(s.price_per_hour||0).toFixed(0)} / hour</span><span class="status">${state}</span><button type="button" class="select-button" ${selectable?'':'disabled'}>${selectable?'Select slot':state}</button></div>`;
  }).join('');
  grid.querySelectorAll('.slot-card').forEach(card=>{
    card.addEventListener('click',e=>{if(e.target.closest('button')?.disabled)return;chooseSlot(card.dataset.id);});
    card.querySelector('button')?.addEventListener('click',e=>{e.stopPropagation();chooseSlot(card.dataset.id);});
  });
  applyVehicleFilter();
}
async function refreshParkingStats(){
  const l=locationId.value;if(!l)return;
  try{const r=await fetch(`api/slots.php?location_id=${encodeURIComponent(l)}`,{cache:'no-store'});const j=await r.json();if(!j.ok)throw new Error(j.message);const total=j.slots.length,available=j.slots.filter(x=>x.available).length,full=total-available;document.getElementById('parkingStats').innerHTML=`<span class="parking-stat">🟢 ${available} Available</span><span class="parking-stat full">🔴 ${full} Occupied / Full</span><span class="parking-stat total">${total} Total spaces</span>`;}catch(e){document.getElementById('parkingStats').innerHTML='<span class="parking-stat total">Availability unavailable</span>';}
}
async function loadSlots(){
  const l=locationId.value;if(!l){renderSlots();return;}
  if(loading)return; loading=true;
  const d=dateEl.value,s=startEl.value,e=endEl.value;
  if(e&&s&&e<=s){loading=false;renderSlots();return;}
  grid.innerHTML='<div class="loading-line">Checking live slots…</div>';
  try{
    let url=`api/slots.php?location_id=${encodeURIComponent(l)}`;
    if(d)url+=`&date=${encodeURIComponent(d)}`;if(s)url+=`&start=${encodeURIComponent(s)}`;if(e)url+=`&end=${encodeURIComponent(e)}`;
    const r=await fetch(url,{cache:'no-store'});const j=await r.json();if(!j.ok)throw new Error(j.message);slots=Array.isArray(j.slots)?j.slots:[];renderSlots();
  }catch(err){grid.innerHTML='<div class="empty">'+esc(err.message)+'</div>';}finally{loading=false;}
}
function applyVehicleFilter(){
  if(!grid)return;
  const t=(vehicleType?.value||'').toLowerCase();
  let visible=0;
  grid.querySelectorAll('.slot-card').forEach(card=>{
    const st=(card.dataset.type||'all').toLowerCase();
    const match=!t||st==='all'||st===t;
    card.classList.toggle('type-hidden',!match);
    if(match)visible++;
  });
  let note=grid.querySelector('.type-empty');
  if(!visible && slots.length){
    if(!note){note=document.createElement('div');note.className='empty type-empty';grid.appendChild(note);}
    note.textContent='No slots are configured for '+(t?t.toUpperCase():'this vehicle')+'.';
  }else if(note)note.remove();
}
function syncVehicle(){
  if(!vehicleId)return;
  const o=vehicleId.options[vehicleId.selectedIndex];const isNew=o?.dataset?.new==='1';
  vehicleType.value=isNew?'':(o?.dataset?.type||'');vehicleNumber.value=isNew?'':(o?.textContent?.split('·')[0]?.trim()||'');vehicleNumber.readOnly=false;vehicleNumber.placeholder=isNew?'e.g. MH31AB1234':'You can edit the vehicle number';
  // Never reload/re-fetch the page when a vehicle option changes.
  applyVehicleFilter();updateFee();
}
function chooseSlot(id){const s=slots.find(x=>String(x.id)===String(id));if(!s||!s.available||!typeMatches(s))return;slotId.value=s.id;document.querySelectorAll('.slot-card').forEach(x=>x.classList.remove('selected'));document.querySelector(`.slot-card[data-id="${CSS.escape(String(id))}"]`)?.classList.add('selected');document.getElementById('sumSlot').textContent=s.slot_number;document.getElementById('sumRate').textContent='₹'+Number(s.price_per_hour||0).toFixed(0)+'/hour';updateFee();}
function updateFee(){const s=slots.find(x=>String(x.id)===String(slotId.value));if(!s){document.getElementById('sumHours').textContent='—';document.getElementById('sumTotal').textContent='₹0';return;}if(!startEl.value||!endEl.value||endEl.value<=startEl.value){document.getElementById('sumHours').textContent='—';document.getElementById('sumTotal').textContent='₹0';return;}const a=startEl.value.split(':').map(Number),b=endEl.value.split(':').map(Number),mins=(b[0]*60+b[1])-(a[0]*60+a[1]),hours=Math.max(1,Math.ceil(mins/60));document.getElementById('sumHours').textContent=hours+' hour'+(hours>1?'s':'');document.getElementById('sumTotal').textContent='₹'+(hours*Number(s.price_per_hour||0)).toFixed(2);}
async function loadSelectedPlaceInfo(){const img=document.getElementById('selectedPlacePhoto'),desc=document.getElementById('selectedPlaceDescription');if(!img||!desc)return;const name=<?php echo json_encode($placeName);?>,label=<?php echo json_encode($placeLabel);?>,address=<?php echo json_encode($placeAddress);?>,lat=<?php echo json_encode($placeLat);?>,lon=<?php echo json_encode($placeLon);?>;const cleanName=(name||'Selected destination').trim();const cleanLabel=(label||'place').trim();if(address)desc.textContent=cleanName+' is a nearby '+cleanLabel.toLowerCase()+' destination in '+address+'.';else desc.textContent=cleanName+' is a nearby '+cleanLabel.toLowerCase()+' destination.';try{const params=new URLSearchParams({name:cleanName,label:cleanLabel,address:address||'',lat:lat??'',lon:lon??''});const gr=await fetch('api/google-place.php?'+params.toString());if(gr.ok){const gj=await gr.json();if(gj.ok&&gj.photo_url){img.src=gj.photo_url;return;}}}catch(e){}try{const queries=[cleanName+' '+address,cleanName+' '+cleanLabel].filter(Boolean);for(const query of queries){const q=encodeURIComponent(query);const r=await fetch('https://commons.wikimedia.org/w/api.php?action=query&generator=search&gsrsearch='+q+'&gsrnamespace=6&gsrlimit=3&prop=imageinfo&iiprop=url&iiurlwidth=700&format=json&origin=*');const j=await r.json();const pages=j.query?.pages||{};const first=Object.values(pages).find(x=>x?.imageinfo?.[0]?.thumburl||x?.imageinfo?.[0]?.url);const photo=first?.imageinfo?.[0]?.thumburl||first?.imageinfo?.[0]?.url||'';if(photo){img.src=photo;break;}}}catch(e){}}
loadSelectedPlaceInfo();
vehicleId?.addEventListener('change',syncVehicle);
vehicleType.addEventListener('change',()=>{applyVehicleFilter();slotId.value='';document.getElementById('sumSlot').textContent='—';document.getElementById('sumRate').textContent='₹0/hour';updateFee();});
[dateEl,startEl,endEl].forEach(x=>x.addEventListener('change',()=>{loadSlots();updateFee();}));
document.getElementById('bookingForm').addEventListener('submit',e=>{if(!slotId.value){e.preventDefault();alert('Please select an available parking slot.');}});
if(locationId.value){refreshParkingStats();loadSlots();} if(vehicleId)syncVehicle();
</script><?php include __DIR__."/partials/assistant.php"; ?>
</body></html>
