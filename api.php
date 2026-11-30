<?php
session_start();
require_once __DIR__ . "/config/database.php";
header("Content-Type: application/json; charset=utf-8");

function out($ok,$message="",$extra=[]){echo json_encode(array_merge(["ok"=>$ok,"message"=>$message],$extra));exit;}
function input(){ $raw=file_get_contents("php://input"); $d=json_decode($raw,true); return is_array($d)?$d:$_POST; }
function clean($v){return trim((string)$v);}
function jsonError($msg){out(false,$msg);}

if (!$conn || $conn->connect_errno) out(false,"Database connection unavailable. Please start MySQL in XAMPP.");

$d=input(); $action=clean($d["action"]??"");

if($action==="register"){
    $name=clean($d["name"]??"");$email=strtolower(clean($d["email"]??""));$password=(string)($d["password"]??"");
    if($name===""||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($password)<6) out(false,"Please enter a valid name, email and password of at least 6 characters.");
    $q=$conn->prepare("SELECT id FROM users WHERE email=? LIMIT 1");$q->bind_param("s",$email);$q->execute();
    if($q->get_result()->num_rows) out(false,"An account with this email already exists.");
    $hash=password_hash($password,PASSWORD_DEFAULT);
    $q=$conn->prepare("INSERT INTO users (name,email,phone,password,role) VALUES (?,?,NULL,?,'user')");
    $q->bind_param("sss",$name,$email,$hash);
    if(!$q->execute()) out(false,"Account could not be created. Please try again.");
    out(true,"Account created successfully. You can now sign in.");
}
if($action==="login"){
    $email=strtolower(clean($d["email"]??""));$password=(string)($d["password"]??"");
    $q=$conn->prepare("SELECT id,name,password,role FROM users WHERE email=? LIMIT 1");$q->bind_param("s",$email);$q->execute();$u=$q->get_result()->fetch_assoc();
    if(!$u||!password_verify($password,$u["password"])) out(false,"Incorrect email or password.");
    session_regenerate_id(true);$_SESSION["user_id"]=(int)$u["id"];$_SESSION["user_name"]=$u["name"];$_SESSION["role"]=$u["role"];
    out(true,"Login successful.",["redirect"=>strtolower($u["role"])==="admin"?"admin-dashboard.php":"dashboard.php"]);
}
if($action==="send_otp"){
    require_once __DIR__."/config/mail.php";
    $email=strtolower(clean($d["email"]??""));
    if(!filter_var($email,FILTER_VALIDATE_EMAIL)) out(false,"Enter a valid email address.");
    $q=$conn->prepare("SELECT id,name FROM users WHERE email=? LIMIT 1");$q->bind_param("s",$email);$q->execute();$u=$q->get_result()->fetch_assoc();
    if(!$u) out(false,"No account was found with that email address.");
    $otp=(string)random_int(100000,999999);$hash=password_hash($otp,PASSWORD_DEFAULT);$expires=date("Y-m-d H:i:s",time()+600);
    $conn->query("DELETE FROM password_otps WHERE user_id=".(int)$u["id"]);
    $q=$conn->prepare("INSERT INTO password_otps (user_id,otp_hash,expires_at,used) VALUES (?,?,?,0)");$q->bind_param("iss",$u["id"],$hash,$expires);
    if(!$q->execute()) out(false,"Could not create a verification code.");
    $subject="Smart Parking password reset code";
    $body="Hello ".($u["name"]??"User").",\n\nYour Smart Parking verification code is: ".$otp."\n\nThis code expires in 10 minutes and can be used once.\n\nIf you did not request this, you can ignore this email.";
    if(!send_smtp_mail($email,$subject,$body)) out(false,"Email OTP is not configured. Add your SMTP/Gmail App Password in config/mail.php.");
    out(true,"A 6-digit verification code was sent to your registered email.");
}
if($action==="reset_password"){
    $email=strtolower(clean($d["email"]??""));$otp=clean($d["otp"]??"");$password=(string)($d["password"]??"");
    if(!preg_match('/^\d{6}$/',$otp)||strlen($password)<6) out(false,"Enter the 6-digit code and a password of at least 6 characters.");
    $q=$conn->prepare("SELECT u.id,o.id otp_id,o.otp_hash,o.expires_at,o.used FROM users u JOIN password_otps o ON o.user_id=u.id WHERE u.email=? ORDER BY o.id DESC LIMIT 1");$q->bind_param("s",$email);$q->execute();$r=$q->get_result()->fetch_assoc();
    if(!$r||$r["used"]||strtotime($r["expires_at"])<time()||!password_verify($otp,$r["otp_hash"])) out(false,"The verification code is invalid or expired.");
    $hash=password_hash($password,PASSWORD_DEFAULT);$conn->begin_transaction();
    try{$q=$conn->prepare("UPDATE users SET password=? WHERE id=?");$q->bind_param("si",$hash,$r["id"]);$q->execute();$q=$conn->prepare("UPDATE password_otps SET used=1 WHERE id=?");$q->bind_param("i",$r["otp_id"]);$q->execute();$conn->commit();out(true,"Password reset successfully. You can now sign in.");}catch(Throwable $e){$conn->rollback();out(false,"Password reset failed. Please try again.");}
}
if($action==="assistant"){
    $message=trim((string)($d["message"]??""));
    if($message==='') out(false,"Please enter a question.");

    // Optional full AI mode. The API key stays on the PHP server.
    $history=is_array($d["history"]??null)?$d["history"]:[];
    $history=array_slice($history,-12);
    $system="You are SmartPark AI, the helpful assistant built into a Smart Parking Management System.\n"
      ."Answer the user's question directly and naturally. You can answer general questions, study questions, technology, coding, travel, writing, maths, everyday questions, and SmartPark questions.\n"
      ."When the question is about this website, be accurate: SmartPark uses PHP, MySQL, XAMPP, OpenStreetMap/Nominatim/Overpass for map/place discovery, registered parking facilities for live slot availability, vehicle records, bookings, and password-reset OTP.\n"
      ."Never invent live parking availability, booking records, account data, prices, or locations. If the website does not provide live data for something, say so clearly.\n"
      ."Keep answers concise but useful. If the user asks in Hinglish/Hindi, answer in the same style. Do not claim to have performed actions that you cannot perform.\n";
    $apiKey=defined('GEMINI_API_KEY')?GEMINI_API_KEY:'';
    if(!defined('GEMINI_API_KEY')){ @require_once __DIR__.'/config/ai.php'; $apiKey=GEMINI_API_KEY; }
    if($apiKey!=='' && strpos($apiKey,'PASTE_YOUR_')!==0){
        $contents=[];
        foreach($history as $h){
            if(!is_array($h)) continue;
            $role=(($h['role']??'user')==='assistant')?'model':'user';
            $text=trim((string)($h['content']??''));
            if($text!=='') $contents[]=['role'=>$role,'parts'=>[['text'=>$text]]];
        }
        $contents[]=['role'=>'user','parts'=>[['text'=>$message]]];
        $payload=json_encode(['system_instruction'=>['parts'=>[['text'=>$system]]],'contents'=>$contents,'generationConfig'=>['temperature'=>0.6,'maxOutputTokens'=>900]],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $ch=curl_init('https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode(GEMINI_MODEL).':generateContent');
        curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$payload,CURLOPT_HTTPHEADER=>['Content-Type: application/json','x-goog-api-key: '.$apiKey],CURLOPT_TIMEOUT=>35,CURLOPT_CONNECTTIMEOUT=>8]);
        $body=curl_exec($ch); $code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
        if($body!==false && $code>=200 && $code<300){
            $j=json_decode($body,true); $reply='';
            foreach(($j['candidates'][0]['content']['parts']??[]) as $part) $reply.=(string)($part['text']??'');
            if(trim($reply)!=='') out(true,'',['reply'=>trim($reply),'source'=>'gemini']);
        }
    }

    // Reliable local fallback when an AI key is not configured or the AI service is unavailable.
    $m=strtolower($message);
    $reply="I can help with SmartPark, booking, parking, vehicles, login, OTP, PHP, MySQL, XAMPP, coding and general questions. Ask me anything and I'll do my best to help.";
    if(strpos($m,'what is')!==false||strpos($m,'smartpark')!==false||strpos($m,'website')!==false) $reply="SmartPark is a parking management website where users can find nearby places and parking, view SmartPark live slot availability, manage vehicles and reserve parking slots.";
    elseif(strpos($m,'book')!==false||strpos($m,'reserve')!==false) $reply="To book: open Find Parking, choose a destination or SmartPark parking result, select an available slot, choose your vehicle, date and time, then confirm the booking. The server checks the slot before saving the reservation.";
    elseif(strpos($m,'vehicle number')!==false||strpos($m,'vehicle')!==false) $reply="Open My Vehicles to save a vehicle, or on Book a Slot choose “Enter a new vehicle” and enter the vehicle type and number. The new vehicle can be saved with the booking.";
    elseif(strpos($m,'forgot')!==false||strpos($m,'password')!==false) $reply="Use Forgot Password on the login page, enter your registered email, verify the 6-digit OTP and set a new password. The OTP is single-use and expires after 10 minutes.";
    elseif(strpos($m,'otp')!==false) $reply="The password-reset OTP is a 6-digit verification code sent to the registered email. It expires after 10 minutes and can be used once.";
    elseif(strpos($m,'parking')!==false||strpos($m,'slot')!==false) $reply="Find Parking can use your current location or a searched destination. Mapped parking comes from OpenStreetMap, while live availability is available only for parking facilities registered in SmartPark.";
    elseif(strpos($m,'login')!==false||strpos($m,'sign in')!==false) $reply="Use your registered email and password on the Login page. A successful login starts your SmartPark session and opens the dashboard.";
    elseif(strpos($m,'php')!==false) $reply="PHP runs the server-side part of SmartPark: sessions, registration, login, database queries, bookings, vehicles, password reset and API endpoints.";
    elseif(strpos($m,'mysql')!==false||strpos($m,'database')!==false) $reply="MySQL stores SmartPark users, vehicles, locations, parking slots, bookings and password-reset data. PHP communicates with MySQL using prepared statements.";
    elseif(strpos($m,'xampp')!==false||strpos($m,'apache')!==false) $reply="For local testing, start Apache and MySQL in XAMPP, place the project inside C:\\xampp\\htdocs\\Smart-Parking-System, then open http://localhost/Smart-Parking-System/.";
    elseif(strpos($m,'error')!==false||strpos($m,'not working')!==false) $reply="First check that Apache and MySQL are running, the smart_parking database exists, and the project is inside C:\\xampp\\htdocs\\Smart-Parking-System. If you share the exact error text, I can troubleshoot it.";
    out(true,'',['reply'=>$reply,'source'=>'local']);
}
out(false,"Unsupported request.");