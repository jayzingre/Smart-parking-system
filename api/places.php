<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/maps.php';

function out($data, $status=200){ http_response_code($status); echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit; }
function http_get($url){
    $ch=curl_init($url);
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>true,CURLOPT_TIMEOUT=>15,CURLOPT_CONNECTTIMEOUT=>7,CURLOPT_USERAGENT=>'SmartPark/1.0 (parking management application)']);
    $body=curl_exec($ch); $code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
    if($body===false || $code>=400) return null; return $body;
}
function distance_km($lat1,$lon1,$lat2,$lon2){
    $p=M_PI/180; $a=.5-cos(($lat2-$lat1)*$p)/2+cos($lat1*$p)*cos($lat2*$p)*(1-cos(($lon2-$lon1)*$p))/2;
    return 12742*asin(sqrt($a));
}
function registered_parking($conn,$lat,$lon,$radiusKm=10){
    $rows=[];
    $q=$conn->query("SELECT l.id,l.name,l.address,l.latitude,l.longitude,l.place_type, COUNT(p.id) total_slots, SUM(CASE WHEN p.status='available' THEN 1 ELSE 0 END) available_slots FROM locations l LEFT JOIN parking_slots p ON p.location_id=l.id WHERE l.latitude IS NOT NULL AND l.longitude IS NOT NULL GROUP BY l.id ORDER BY l.id DESC");
    if($q) while($r=$q->fetch_assoc()){
        $d=distance_km($lat,$lon,(float)$r['latitude'],(float)$r['longitude']);
        if($d<=$radiusKm){ $r['distance_km']=round($d,2); $r['total_slots']=(int)$r['total_slots']; $r['available_slots']=(int)($r['available_slots']??0); $rows[]=$r; }
    }
    usort($rows,function($a,$b){return $a['distance_km']<=>$b['distance_km'];}); return $rows;
}
function osm_nearby($lat,$lon,$radius=5000,$kind='all'){
    $filters=[
      'parking'=>['nwr[amenity=parking]','Parking'],
      'mall'=>['nwr[shop=mall]','Mall'],
      'hotel'=>['nwr[tourism=hotel]','Hotel'],
      'restaurant'=>['nwr[amenity=restaurant]','Restaurant'],
      'hospital'=>['nwr[amenity=hospital]','Hospital'],
      'park'=>['nwr[leisure=park]','Park'],
      'ground'=>['nwr[leisure=pitch]','Ground'],
      'cinema'=>['nwr[amenity=cinema]','Cinema'],
      'school'=>['nwr[amenity=school]','School'],
      'college'=>['nwr[amenity=college]','College'],
      'station'=>['nwr[railway=station]','Railway Station']
    ];
    $types=$kind==='all'?array_keys($filters):[$kind];
    $parts=[];
    foreach($types as $t){ if(!isset($filters[$t])) continue; $parts[]=$filters[$t][0].'(around:'.$radius.','.$lat.','.$lon.');'; }
    if(!$parts) return [];
    $query='[out:json][timeout:20];('.implode('',$parts).');out center tags;';
    $body=null;
    $overpassServers=[OVERPASS_URL,'https://overpass.kumi.systems/api/interpreter'];
    foreach($overpassServers as $server){
      $body=http_get($server.'?data='.rawurlencode($query));
      if($body) break;
    }
    if(!$body) return [];
    $json=json_decode($body,true); if(!isset($json['elements'])) return [];
    $out=[]; $seen=[];
    foreach($json['elements'] as $e){
      $tags=$e['tags']??[]; $name=trim($tags['name']??''); if($name==='') continue;
      $plat=$e['lat']??($e['center']['lat']??null); $plon=$e['lon']??($e['center']['lon']??null); if($plat===null||$plon===null) continue;
      $d=distance_km($lat,$lon,$plat,$plon); if($d*1000>$radius) continue;
      $amen=$tags['amenity']??''; $shop=$tags['shop']??''; $tour=$tags['tourism']??''; $leis=$tags['leisure']??''; $rail=$tags['railway']??'';
      $type=$kind;
      if($kind==='all'){
        $type=$amen==='parking'?'parking':($shop==='mall'?'mall':($tour==='hotel'?'hotel':($amen==='restaurant'?'restaurant':($amen==='hospital'?'hospital':($leis==='park'?'park':($leis==='pitch'?'ground':($amen==='cinema'?'cinema':($amen==='school'?'school':($amen==='college'?'college':($rail==='station'?'station':'place'))))))))));
      }
      $key=$name.'|'.$plat.'|'.$plon; if(isset($seen[$key])) continue; $seen[$key]=1;
      $out[]=['name'=>$name,'type'=>$type,'label'=>$filters[$type][1]??'Place','lat'=>(float)$plat,'lon'=>(float)$plon,'distance_km'=>round($d,2),'address'=>trim(($tags['addr:housenumber']??'').' '.($tags['addr:street']??''))];
    }
    usort($out,function($a,$b){return $a['distance_km']<=>$b['distance_km'];}); return array_slice($out,0,80);
}
$action=$_GET['action']??'';
if($action==='reverse'){
  $lat=(float)($_GET['lat']??0);$lon=(float)($_GET['lon']??0); if(!$lat||!$lon) out(['ok'=>false,'message'=>'Invalid coordinates'],400);
  $body=http_get(NOMINATIM_URL.'/reverse?format=jsonv2&lat='.rawurlencode($lat).'&lon='.rawurlencode($lon).'&zoom=18&addressdetails=1&accept-language=en');
  if(!$body) out(['ok'=>false,'message'=>'Location service unavailable'],502);
  $j=json_decode($body,true); out(['ok'=>true,'location'=>$j]);
}
if($action==='search'){
  $q=trim($_GET['q']??''); if(strlen($q)<2) out(['ok'=>false,'message'=>'Enter at least 2 characters'],400);
  $body=http_get(NOMINATIM_URL.'/search?format=jsonv2&addressdetails=1&limit=8&q='.rawurlencode($q).'&accept-language=en');
  if(!$body) out(['ok'=>false,'message'=>'Place search unavailable'],502);
  $j=json_decode($body,true)?:[]; $res=[]; foreach($j as $x){$res[]=['name'=>$x['display_name']??$x['name']??'Place','lat'=>(float)$x['lat'],'lon'=>(float)$x['lon'],'type'=>$x['type']??'place','class'=>$x['class']??''];} out(['ok'=>true,'results'=>$res]);
}
if($action==='nearby'){
  $lat=(float)($_GET['lat']??0);$lon=(float)($_GET['lon']??0);$radius=min(10000,max(500,(int)($_GET['radius']??5000)));$kind=$_GET['kind']??'all'; if(!$lat||!$lon) out(['ok'=>false,'message'=>'Invalid coordinates'],400);
  out(['ok'=>true,'registered_parking'=>registered_parking($conn,$lat,$lon,$radius/1000),'places'=>osm_nearby($lat,$lon,$radius,$kind)]);
}
out(['ok'=>false,'message'=>'Unknown action'],400);
