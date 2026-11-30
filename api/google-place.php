<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__.'/../config/maps.php';
$name=trim($_GET['name']??''); $label=trim($_GET['label']??''); $address=trim($_GET['address']??'');
$key=defined('GOOGLE_MAPS_API_KEY')?trim(GOOGLE_MAPS_API_KEY):'';
if($key===''||$key==='PASTE_YOUR_GOOGLE_MAPS_API_KEY_HERE'||$name===''){echo json_encode(['ok'=>false]);exit;}
$query=trim($name.' '.($address?:$label));
$payload=json_encode(['textQuery'=>$query,'maxResultCount'=>1],JSON_UNESCAPED_UNICODE);
$ch=curl_init('https://places.googleapis.com/v1/places:searchText');
curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$payload,CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-Goog-Api-Key: '.$key,'X-Goog-FieldMask: places.id,places.displayName,places.formattedAddress,places.location,places.photos'],CURLOPT_TIMEOUT=>12]);
$raw=curl_exec($ch);$http=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
$j=json_decode($raw?:'',true);$place=$j['places'][0]??null;$photo=$place['photos'][0]['name']??'';
if(!$place||!$photo||$http<200||$http>=300){echo json_encode(['ok'=>false]);exit;}
$photoUrl='https://places.googleapis.com/v1/'.ltrim($photo,'/').'/media?maxWidthPx=1000&maxHeightPx=600&key='.rawurlencode($key);
echo json_encode(['ok'=>true,'photo_url'=>$photoUrl,'place'=>$place],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
