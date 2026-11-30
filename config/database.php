<?php
/* SmartPark database connection + automatic migration for existing XAMPP installs. */
$host="localhost";$user="root";$password="";$database="smart_parking";
mysqli_report(MYSQLI_REPORT_OFF);
$conn=new mysqli($host,$user,$password);
if($conn->connect_errno){$conn=null;return;}
$conn->set_charset("utf8mb4");
/* Create/select the project database automatically so the user does not need to rerun setup.php. */
$conn->query("CREATE DATABASE IF NOT EXISTS smart_parking CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
if(!$conn->select_db($database)){$conn=null;return;}

/* Existing installations from older ZIPs may not have the payments table. */
$conn->query("CREATE TABLE IF NOT EXISTS payments (
 id INT AUTO_INCREMENT PRIMARY KEY,
 booking_id INT NOT NULL UNIQUE,
 user_id INT NOT NULL,
 method VARCHAR(20) NOT NULL DEFAULT 'cash',
 amount DECIMAL(10,2) NOT NULL DEFAULT 0,
 status VARCHAR(20) NOT NULL DEFAULT 'pending',
 transaction_id VARCHAR(80) NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB");
/* Repair payment tables created by older project versions. */
foreach ([
  "ALTER TABLE payments ADD COLUMN booking_id INT NOT NULL",
  "ALTER TABLE payments ADD COLUMN user_id INT NOT NULL",
  "ALTER TABLE payments ADD COLUMN method VARCHAR(20) NOT NULL DEFAULT 'cash'",
  "ALTER TABLE payments ADD COLUMN amount DECIMAL(10,2) NOT NULL DEFAULT 0",
  "ALTER TABLE payments ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'pending'",
  "ALTER TABLE payments ADD COLUMN transaction_id VARCHAR(80) NULL",
  "ALTER TABLE payments ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP"
] as $migration) { $conn->query($migration); }


/* Existing installations may contain only car slots (sometimes with ₹0). Fix those and
   automatically add slots for every supported vehicle type. */
$hasLocations=false;
$lr=$conn->query("SHOW TABLES LIKE 'locations'");
if($lr && $lr->num_rows){
  $hasLocations=true;
  $r=$conn->query("SELECT id FROM locations ORDER BY id LIMIT 1");
  if($r && $r->num_rows===0){
    $conn->query("INSERT INTO locations(name,address,latitude,longitude,place_type) VALUES('Central Parking','Nagpur, Maharashtra, India',21.1458,79.0882,'parking')");
  }
}
if($hasLocations){
  $locR=$conn->query("SELECT id FROM locations ORDER BY id LIMIT 1");
  $loc=$locR?$locR->fetch_assoc():null;
  if($loc){
    $locId=(int)$loc['id'];
    /* Repair zero/NULL rates without changing intentionally configured positive rates. */
    $conn->query("UPDATE parking_slots SET price_per_hour=CASE
      WHEN LOWER(slot_type) IN ('bike','scooter') THEN 30
      WHEN LOWER(slot_type)='cycle' THEN 20
      WHEN LOWER(slot_type)='ev' THEN 60
      WHEN LOWER(slot_type)='other' THEN 50
      ELSE 50 END WHERE location_id={$locId} AND (price_per_hour IS NULL OR price_per_hour<=0)");

    $seed=[
      ['bike','B',30,4],['scooter','C',30,4],['cycle','D',20,2],
      ['ev','E',60,2],['other','F',50,2]
    ];
    foreach($seed as $s){
      [$stype,$prefix,$price,$want]=$s;
      $stmt=$conn->prepare("SELECT COUNT(*) n FROM parking_slots WHERE location_id=? AND LOWER(slot_type)=LOWER(?)");
      $count=0;
      if($stmt){$stmt->bind_param('is',$locId,$stype);$stmt->execute();$res=$stmt->get_result();$count=(int)($res->fetch_assoc()['n']??0);$stmt->close();}
      if($count<$want){
        $ins=$conn->prepare("INSERT INTO parking_slots(location_id,slot_number,slot_type,status,price_per_hour) VALUES(?,?,?,'available',?)");
        if($ins){
          for($i=$count+1;$i<=$want;$i++){
            $sn=$prefix.str_pad((string)$i,2,'0',STR_PAD_LEFT);
            $ins->bind_param('issd',$locId,$sn,$stype,$price);$ins->execute();
          }
          $ins->close();
        }
      }
    }
  }
}
?>
