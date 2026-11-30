<?php
/* SMTP settings. Never commit real credentials. For Gmail use a Google App Password. */
const SMTP_HOST="smtp.gmail.com";
const SMTP_PORT=587;
const SMTP_USERNAME="YOUR_GMAIL_ADDRESS";
const SMTP_PASSWORD="YOUR_GMAIL_APP_PASSWORD";
const SMTP_FROM_EMAIL="YOUR_GMAIL_ADDRESS";
const SMTP_FROM_NAME="Smart Parking";

function smtp_read($fp){$line='';while($l=fgets($fp,515)){$line.=$l;if(isset($l[3])&&$l[3]===' ')break;}return $line;}
function smtp_cmd($fp,$cmd,$expected){fwrite($fp,$cmd."\r\n");$r=smtp_read($fp);return substr($r,0,3)===(string)$expected;}
function send_smtp_mail($to,$subject,$body){
    if(str_contains(SMTP_USERNAME,"YOUR_")||str_contains(SMTP_PASSWORD,"YOUR_"))return false;
    $fp=@stream_socket_client("tcp://".SMTP_HOST.":".SMTP_PORT,$errno,$errstr,15,STREAM_CLIENT_CONNECT);
    if(!$fp)return false;stream_set_timeout($fp,15);smtp_read($fp);
    if(!smtp_cmd($fp,"EHLO localhost",250))return false;
    fwrite($fp,"STARTTLS\r\n");if(substr(smtp_read($fp),0,3)!=="220")return false;
    if(!stream_socket_enable_crypto($fp,true,STREAM_CRYPTO_METHOD_TLS_CLIENT))return false;
    if(!smtp_cmd($fp,"EHLO localhost",250))return false;
    if(!smtp_cmd($fp,"AUTH LOGIN",334))return false;
    if(!smtp_cmd($fp,base64_encode(SMTP_USERNAME),334))return false;
    if(!smtp_cmd($fp,base64_encode(SMTP_PASSWORD),235))return false;
    if(!smtp_cmd($fp,"MAIL FROM:<".SMTP_FROM_EMAIL.">",250))return false;
    if(!smtp_cmd($fp,"RCPT TO:<".$to.">",250))return false;
    if(!smtp_cmd($fp,"DATA",354))return false;
    $headers="From: ".SMTP_FROM_NAME." <".SMTP_FROM_EMAIL.">\r\nTo: <".$to.">\r\nSubject: ".$subject."\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n";
    fwrite($fp,$headers."\r\n".str_replace("\n","\r\n",$body)."\r\n.\r\n");
    $ok=substr(smtp_read($fp),0,3)==="250";fwrite($fp,"QUIT\r\n");fclose($fp);return $ok;
}