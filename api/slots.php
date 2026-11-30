<?php
header('Content-Type: application/json; charset=utf-8'); session_start();
require_once __DIR__.'/../config/database.php';
function outj($d,$s=200){http_response_code($s);echo json_encode($d,JSON_UNESCAPED_UNICODE);exit;}
if(!isset($_SESSION['user_id'])) outj(['ok'=>false,'message'=>'Login required'],401);
if(!$conn) outj(['ok'=>false,'message'=>'Database unavailable. Start MySQL in XAMPP.'],500);
$loc=(int)($_GET['location_id']??0); $date=$_GET['date']??date('Y-m-d'); $start=$_GET['start']??''; $end=$_GET['end']??''; $type=strtolower(trim($_GET['vehicle_type']??''));
if(!$loc) outj(['ok'=>false,'message'=>'Select a parking location'],400);
$sql="SELECT p.id,p.slot_number,p.slot_type,p.status,p.price_per_hour, l.name location_name FROM parking_slots p JOIN locations l ON l.id=p.location_id WHERE p.location_id=? ORDER BY p.slot_number";
$st=$conn->prepare($sql);$st->bind_param('i',$loc);$st->execute();$rs=$st->get_result();$out=[];
while($r=$rs->fetch_assoc()){
  $available=$r['status']==='available';
  if($start && $end){$q=$conn->prepare("SELECT id FROM bookings WHERE slot_id=? AND booking_date=? AND status IN ('confirmed','booked','pending') AND start_time < ? AND end_time > ? LIMIT 1");$q->bind_param('isss',$r['id'],$date,$end,$start);$q->execute();if($q->get_result()->num_rows)$available=false;}
  
  $price=(float)$r['price_per_hour'];
  if($price<=0){$stype=strtolower((string)$r['slot_type']);$price=($stype==='bike'||$stype==='scooter')?30:(($stype==='ev')?60:50);}
  $r['available']=$available; $r['price_per_hour']=$price; $out[]=$r;
}
outj(['ok'=>true,'slots'=>$out]);
