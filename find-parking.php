<?php
session_start(); require_once 'config/database.php';
if(!isset($_SESSION['user_id'])){header('Location: index.html');exit;}
$userId=(int)$_SESSION['user_id'];
$u=$conn->prepare('SELECT name,role FROM users WHERE id=? LIMIT 1');$u->bind_param('i',$userId);$u->execute();$usr=$u->get_result()->fetch_assoc();
$name=$usr['name']??'User';$role=strtolower($usr['role']??'user');$initial=strtoupper(substr(trim($name),0,1))?:'U';
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Find Parking | smartpark.</title><link rel="stylesheet" href="css/app.css"><link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin=""><style>
/* Find Parking page-only UX/layout corrections. Existing backend and visual system remain untouched. */
.find-parking-stack{display:block!important;width:100%;margin-top:18px;}
.find-parking-stack>.panel{display:block!important;width:100%;}
.find-parking-stack>.parking-results-panel{margin-top:20px;}
.map-wrap{height:300px;border-radius:22px;overflow:hidden;border:1px solid var(--line);box-shadow:0 18px 50px rgba(12,38,27,.08);max-width:1120px;margin:0 auto;}
#map{height:100%;width:100%;}
.search-suggest{position:absolute;z-index:1200;left:0;right:0;top:58px;background:#fff;border:1px solid var(--line);border-radius:15px;box-shadow:0 20px 40px #0d2a1d18;overflow:hidden;display:none;}
.search-box{position:relative;flex:1;}
.suggest-item{padding:12px 15px;cursor:pointer;border-bottom:1px solid #eef2ef;font-size:12px;}
.suggest-item:hover{background:#f2f8f3;}
.filter-row{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;}
.filter-row .chip.active{background:#173a2a;color:#fff;border-color:#173a2a;}
.result-section{margin-top:4px;}
.result-section+.result-section{margin-top:26px;padding-top:22px;border-top:1px solid #edf1ee;}
.result-section h3{font-size:12px;text-transform:uppercase;letter-spacing:1.1px;color:#7e8984;}
.result-count{font-size:11px;color:var(--muted);margin-top:-4px;margin-bottom:10px;}
.results-list{display:block;width:100%;}
.place-card{display:grid;grid-template-columns:220px minmax(0,1fr) 150px;gap:18px;align-items:center;padding:16px;margin:11px 0;border:1px solid #e4ece7;border-radius:18px;background:#fff;box-shadow:0 8px 25px rgba(12,38,27,.05);overflow:hidden;transition:.2s;}
.place-card.clickable{cursor:pointer;}
.place-card.clickable:hover{transform:translateY(-2px);box-shadow:0 14px 30px rgba(12,38,27,.09);}
.place-photo{width:220px;height:145px;object-fit:cover;border-radius:13px;background:linear-gradient(135deg,#dceee2,#f4f8f5);display:block;}
.place-main{min-width:0;}
.place-main strong{font-size:16px;display:block;line-height:1.3;}
.place-type{color:#2e875b;font-size:11px;font-weight:800;margin-top:4px;}
.place-desc{font-size:12px;color:#68766f;line-height:1.55;margin-top:8px;}
.place-meta{display:flex;gap:12px;flex-wrap:wrap;margin-top:11px;}
.distance{color:#6c7972;font-size:10px;}
.place-availability{margin-top:11px;padding:9px 10px;border-radius:12px;background:#f5faf6;border:1px solid #dfece2;font-size:10px;color:#4d6b58;display:inline-block;}
.place-availability.none{background:#faf6f6;color:#7c6b6d;border-color:#eee1e2;}
.card-actions{display:flex;flex-direction:column;align-items:stretch;gap:8px;min-width:0;}
.card-actions .availability-pill{justify-content:center;}
.availability-pill{display:inline-flex;align-items:center;justify-content:center;gap:5px;padding:7px 9px;border-radius:20px;background:#edf8ef;color:#3d8556;font-size:10px;font-weight:800;white-space:normal;text-align:center;}
.availability-pill.none{background:#fff3f4;color:#ad515c;}
.availability-pill.unknown{background:#f1f4f2;color:#68756e;}
.card-button{display:inline-flex;align-items:center;justify-content:center;padding:9px 11px;border-radius:10px;border:1px solid var(--line);background:#fff;color:#315444;font-weight:800;font-size:10px;cursor:pointer;text-align:center;}
.card-button.primary{border-color:transparent;background:var(--green);color:#fff;}
.empty-inline{padding:22px;border:1px dashed #cbd8ce;border-radius:15px;color:var(--muted);font-size:12px;}
.loading-line{padding:18px 0;color:var(--muted);font-size:12px;}
.location-status{display:none;margin-top:14px;padding:0;color:#47735a;font-size:12px;line-height:1.55;}
.location-status.detecting{display:block;}
.location-status.success,.location-status.error{display:block;}
.location-status strong{display:block;font-size:12px;font-weight:800;}
.location-status span{display:block;margin-top:2px;color:var(--muted);font-weight:500;}
.location-button.detecting{opacity:.72;cursor:wait;}
@media(max-width:900px){.place-card{grid-template-columns:160px minmax(0,1fr);align-items:start;}.place-photo{width:160px;height:125px;}.card-actions{grid-column:2;flex-direction:row;align-items:center;flex-wrap:wrap;}.map-wrap{height:280px;}}
@media(max-width:600px){.place-card{grid-template-columns:1fr;}.place-photo{width:100%;height:180px;}.card-actions{grid-column:auto;flex-direction:row;}.map-wrap{height:240px;}}
</style></head><body>
<aside class="sidebar"><a href="dashboard.php" class="brand"><span class="brand-mark">P</span><span class="brand-name">smart<span>park.</span></span></a><nav class="nav-menu"><div class="nav-section">MAIN</div><a class="nav-item" href="dashboard.php">⌂ <span>Dashboard</span></a><a class="nav-item active" href="find-parking.php">⌖ <span>Find Parking</span></a><a class="nav-item" href="book-slot.php">▣ <span>Book a Slot</span></a><div class="nav-section">MY PARKING</div><a class="nav-item" href="my-bookings.php">◷ <span>My Bookings</span></a><a class="nav-item" href="parking-history.php">↻ <span>Parking History</span></a><a class="nav-item" href="payments.php">₹ <span>Payments</span></a><a class="nav-item" href="my-vehicles.php">▱ <span>My Vehicles</span></a><div class="nav-section">ACCOUNT</div><a class="nav-item" href="profile.php">○ <span>My Profile</span></a><a class="nav-item" href="help-support.php">? <span>Help &amp; Support</span></a><?php if($role==='admin'):?><div class="nav-section">ADMINISTRATION</div><a class="nav-item" href="admin-dashboard.php">▦ <span>Admin Panel</span></a><?php endif;?><a class="nav-item logout" href="logout.php">↪ <span>Logout</span></a></nav></aside>
<header class="topbar"><div><div class="eyebrow">EXPLORE</div><h1>Find Parking</h1><p class="welcome-text">Use your real location or search any place in the world.</p></div><a href="profile.php" class="profile profile-link" aria-label="Open my profile"><div class="avatar"><?php echo $initial;?></div><div><div class="profile-name"><?php echo htmlspecialchars($name);?></div><div class="profile-role"><?php echo ucfirst($role);?> account</div></div></a></header>

<main class="main" style="padding-top:0"><div class="find-hero"><div class="find-content"><div class="eyebrow">REAL LOCATION + LIVE SMARTPARK DATA</div><h2>Find parking around where you are going.</h2><p>Allow GPS access to detect your actual location, or search for a mall, hotel, restaurant, ground, hospital and more.</p><div class="search-row"><div class="search-box"><input id="placeSearch" type="text" autocomplete="off" placeholder="Search a place, landmark, city or area…"><div id="suggestions" class="search-suggest"></div></div><button class="location-button" id="locateBtn">◎ Use Current Location</button></div><div class="filter-row"><button class="chip" data-kind="parking">🅿️ Parking</button><button class="chip" data-kind="mall">🏬 Mall</button><button class="chip" data-kind="restaurant">🍽️ Restaurant</button><button class="chip" data-kind="hotel">🏨 Hotel</button><button class="chip" data-kind="hospital">🏥 Hospital</button><button class="chip" data-kind="park">🌳 Park</button><button class="chip" data-kind="ground">⚽ Ground</button><button class="chip" data-kind="cinema">🎬 Cinema</button></div><div id="locStatus" class="location-status"></div></div></div>
<div class="find-parking-stack"><section class="panel parking-map-panel"><div class="eyebrow">MAP</div><h2>Explore nearby places</h2><p>Real map results around your selected location. SmartPark parking availability comes from your parking database.</p><div class="map-wrap"><div id="map"></div></div></section><section class="panel parking-results-panel"><div class="eyebrow">PARKING RESULTS</div><h2 id="resultHeading">Nearby places &amp; parking</h2><div id="results"><div class="loading-line">Use current location or search a place to load nearby results.</div></div></section></div></main>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script>
const map=L.map('map',{zoomControl:true,scrollWheelZoom:true}).setView([20.5937,78.9629],5);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:19,attribution:'&copy; OpenStreetMap contributors'}).addTo(map);
let markers=[];
let current={lat:null,lon:null};
let selectedKind='all';
const $=id=>document.getElementById(id);
function clearMarkers(){markers.forEach(m=>map.removeLayer(m));markers=[];}
function esc(s){return String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));}
function addMarker(lat,lon,title,html='',cls=''){
 const icon=L.divIcon({className:'sp-marker '+cls,html:'<div style="width:18px;height:18px;border-radius:50%;background:#2e875b;border:3px solid #fff;box-shadow:0 3px 12px #0004"></div>',iconSize:[18,18],iconAnchor:[9,9]});
 const m=L.marker([lat,lon],{icon}).addTo(map).bindPopup('<b>'+esc(title)+'</b>'+ (html?'<br>'+html:''));
 markers.push(m); return m;
}
async function json(url){
 const r=await fetch(url,{headers:{Accept:'application/json'}});
 let j=null; try{j=await r.json();}catch(e){throw new Error('Invalid server response');}
 if(!r.ok||j.ok===false)throw new Error(j.message||'Request failed'); return j;
}
function setStatus(mode,title,detail=''){
 const el=$('locStatus');
 if(!title){el.className='location-status';el.innerHTML='';return;}
 el.className='location-status '+mode;
 el.innerHTML='<strong>'+esc(title)+'</strong>'+(detail?'<span>'+esc(detail)+'</span>':'');
}
function placeIcon(label){return ({Mall:'🏬',Hotel:'🏨',Restaurant:'🍽️',Hospital:'🏥',Park:'🌳',Ground:'⚽',Cinema:'🎬',Parking:'🅿️',School:'🏫',College:'🎓','Railway Station':'🚉'})[label]||'📍';}
function fallbackAddress(a,lat,lon){
 const area=a.suburb||a.neighbourhood||a.quarter||a.village||a.town||a.city_district||a.city||a.municipality||'';
 const city=a.city||a.town||a.village||a.municipality||a.county||'';
 const state=a.state||'';
 const parts=[]; [area,city,state].forEach(v=>{if(v && !parts.includes(v))parts.push(v);});
 return parts.length?parts.join(', '):`${lat.toFixed(5)}, ${lon.toFixed(5)}`;
}
async function reverse(lat,lon){
 const j=await json(`api/places.php?action=reverse&lat=${encodeURIComponent(lat)}&lon=${encodeURIComponent(lon)}`);
 const loc=j.location||{}; const a=loc.address||{}; const readable=fallbackAddress(a,lat,lon);
 return {address:readable,title:readable,raw:loc};
}
async function setLocation(lat,lon,address){
 current={lat:+lat,lon:+lon};
 $('placeSearch').value=address||`${(+lat).toFixed(5)}, ${(+lon).toFixed(5)}`;
 map.setView([+lat,+lon],15); clearMarkers();
 addMarker(+lat,+lon,'Your current location','Location detected successfully.');
 await loadNearby();
}
async function selectPlace(x){
 current={lat:+x.lat,lon:+x.lon};
 $('placeSearch').value=x.name||'';
 $('suggestions').style.display='none';
 map.setView([+x.lat,+x.lon],15); clearMarkers();
 addMarker(+x.lat,+x.lon,x.name||'Selected place',x.address||'Selected location.');
 await loadNearby();
}
function renderMapMarkers(places,parking){
 places.forEach(p=>addMarker(+p.lat,+p.lon,p.name,`${esc(p.label||'Place')} · ${esc(p.distance_km)} km away`));
 parking.forEach(p=>addMarker(+p.latitude,+p.longitude,p.name,`Parking · ${esc(p.available_slots)} available / ${esc(p.total_slots)} total`));
 if(current.lat!==null)addMarker(current.lat,current.lon,'Selected location','');
}
async function photoFor(name,label){
 try{
  const q=encodeURIComponent(name+' '+label);
  const r=await fetch('https://commons.wikimedia.org/w/api.php?action=query&generator=search&gsrsearch='+q+'&gsrnamespace=6&gsrlimit=1&prop=imageinfo&iiprop=url&iiurlwidth=600&format=json&origin=*');
  const j=await r.json(); const pages=j.query?.pages||{}; const first=Object.values(pages)[0];
  return first?.imageinfo?.[0]?.thumburl||first?.imageinfo?.[0]?.url||'';
 }catch(e){return '';}
}
async function attachPhotos(items){await Promise.all(items.map(async p=>{p.photo=await photoFor(p.name,p.label||'place');}));}
function renderResults(j){
 const parking=Array.isArray(j.registered_parking)?j.registered_parking:[];
 const rawPlaces=Array.isArray(j.places)?j.places:[];
 const places=rawPlaces.slice(0,100);
 const allCount=places.length+parking.length;
 $('resultHeading').textContent='Nearby places & parking';
 let html='<div class="result-section"><div class="eyebrow">PARKING RESULTS</div><h2 style="margin:4px 0 2px">Nearby places & parking</h2><div class="result-count">'+allCount+' places found near your location</div><div class="results-list">';
 if(!allCount) html+='<div class="empty-inline">No nearby places were found. Try another location or search again.</div>';
 places.forEach((p,i)=>{
  const icon=placeIcon(p.label);
  const matched=parking.filter(r=>Math.abs(+r.latitude-+p.lat)<0.002 && Math.abs(+r.longitude-+p.lon)<0.002);
  const total=matched.reduce((n,r)=>n+(+r.total_slots||0),0);
  const available=matched.reduce((n,r)=>n+(+r.available_slots||0),0);
  const occupied=Math.max(0,total-available);
  const hasParking=matched.length>0;
  const parkingInfo=hasParking
   ? `<div class="place-meta"><span class="availability-pill ${available?'':'none'}">${available} available</span><span class="distance">${occupied} occupied</span><span class="distance">${total} total</span></div>`
   : (p.type==='parking'
      ? '<div class="place-meta"><span class="availability-pill unknown">Mapped parking · live availability not connected</span></div>'
      : '<div class="place-meta"><span class="availability-pill unknown">No SmartPark facility linked</span></div>');
  html+=`<article class="place-card clickable" data-place-index="${i}">
   <img class="place-photo" data-photo-index="${i}" src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='600' height='380'%3E%3Crect width='100%25' height='100%25' fill='%23e9f4ed'/%3E%3Ctext x='50%25' y='50%25' text-anchor='middle' dominant-baseline='middle' font-family='Arial' font-size='28' fill='%235b806a'%3E${encodeURIComponent(icon+' '+(p.label||'Place'))}%3C/text%3E%3C/svg%3E" alt="${esc(p.name)}">
   <div class="place-main"><strong>${icon} ${esc(p.name)}</strong><div class="place-type">${esc(p.label||'Place')}</div><div class="place-desc">${esc(p.description||'A nearby real-world place found from OpenStreetMap.')}</div><div class="place-meta"><span class="distance">${esc(p.address||'Nearby area')}</span><span class="distance">${esc(p.distance_km)} km away</span></div>${parkingInfo}</div>
   <div class="card-actions"><button type="button" class="card-button">View details →</button>${(p.type==='parking'||hasParking)?`<a class="card-button primary" href="book-slot.php?${hasParking?'location_id='+encodeURIComponent(matched[0].id)+'&':''}place_name=${encodeURIComponent(p.name)}&place_lat=${encodeURIComponent(p.lat)}&place_lon=${encodeURIComponent(p.lon)}&place_label=${encodeURIComponent(p.label||'Place')}&place_address=${encodeURIComponent(p.address||'')}">Book a Slot</a>`:''}</div>
  </article>`;
 });
 parking.forEach(p=>{
  const avail=+p.available_slots||0,total=+p.total_slots||0,occupied=Math.max(0,total-avail);
  html+=`<article class="place-card" data-parking-id="${esc(p.id)}"><div class="place-photo parking-photo">🅿️</div><div class="place-main"><strong>🅿️ ${esc(p.name)}</strong><div class="place-type">Parking</div><div class="place-desc">Parking facility with live SmartPark slot availability.</div><div class="place-meta"><span class="distance">${esc(p.address||'Nearby parking')}</span><span class="distance">${esc(p.distance_km)} km away</span></div><div class="place-meta"><span class="availability-pill ${avail?'':'none'}">${avail} available</span><span class="distance">${occupied} occupied</span><span class="distance">${total} total</span></div></div><div class="card-actions"><a class="card-button primary" href="book-slot.php?location_id=${encodeURIComponent(p.id)}">Book a Slot</a></div></article>`;
 });
 html+='</div></div>';
 $('results').innerHTML=html;
 document.querySelectorAll('[data-place-index]').forEach(card=>card.addEventListener('click',e=>{
  if(e.target.closest('a,button'))return;
  const p=places[+card.dataset.placeIndex];
  if(p) window.location.href='book-slot.php?place_name='+encodeURIComponent(p.name)+'&place_lat='+encodeURIComponent(p.lat)+'&place_lon='+encodeURIComponent(p.lon)+'&place_label='+encodeURIComponent(p.label||'Place')+'&place_address='+encodeURIComponent(p.address||'');
 }));
 attachPhotos(places).then(()=>places.forEach((p,i)=>{const img=document.querySelector(`[data-photo-index="${i}"]`);if(img&&p.photo)img.src=p.photo;}));
}
async function loadNearby(kind=selectedKind){
 if(current.lat===null||current.lon===null)return;
 selectedKind=kind||'all';
 $('results').innerHTML='<div class="loading-line">Finding nearby places and parking…</div>';
 try{
  const j=await json(`api/places.php?action=nearby&lat=${encodeURIComponent(current.lat)}&lon=${encodeURIComponent(current.lon)}&radius=5000&kind=${encodeURIComponent(selectedKind)}`);
  clearMarkers(); renderMapMarkers(j.places||[],j.registered_parking||[]); renderResults(j);
  if(markers.length>0){const group=L.featureGroup(markers);map.fitBounds(group.getBounds().pad(.15),{maxZoom:15});}
 }catch(e){
  $('results').innerHTML='<div class="empty-inline">Unable to load nearby places right now. Please try again.</div>';
 }
}
let timer;
$('placeSearch').addEventListener('input',()=>{
 clearTimeout(timer); const q=$('placeSearch').value.trim();
 if(q.length<3){$('suggestions').style.display='none';return;}
 timer=setTimeout(async()=>{
  try{
   const j=await json(`api/places.php?action=search&q=${encodeURIComponent(q)}`);
   $('suggestions').innerHTML=(j.results||[]).map((x,i)=>`<div class="suggest-item" data-i="${i}">📍 ${esc(x.name)}</div>`).join('');
   $('suggestions').style.display=j.results?.length?'block':'none';
   document.querySelectorAll('.suggest-item').forEach(el=>el.onclick=()=>selectPlace(j.results[+el.dataset.i]));
  }catch(e){$('suggestions').style.display='none';}
 },350);
});
document.addEventListener('click',e=>{if(!e.target.closest('.search-box'))$('suggestions').style.display='none';});
$('locateBtn').onclick=()=>{
 if(!navigator.geolocation){setStatus('error','Location is not supported by this browser.','Please search for a place manually.');return;}
 const btn=$('locateBtn');btn.disabled=true;btn.classList.add('detecting');
 setStatus('detecting','Detecting your current location…','Please wait while we find your location.');
 navigator.geolocation.getCurrentPosition(async pos=>{
  try{
   const lat=pos.coords.latitude,lon=pos.coords.longitude;
   const a=await reverse(lat,lon);
   await setLocation(lat,lon,a.address);
   setStatus('success','Location detected.','Nearby places and parking are ready.');
  }catch(e){setStatus('error','Could not finish location lookup.','Please try again or search a place manually.');}
  finally{btn.disabled=false;btn.classList.remove('detecting');}
 },()=>{btn.disabled=false;btn.classList.remove('detecting');setStatus('error','Location permission was denied or unavailable.','You can search any place manually.');},{enableHighAccuracy:true,timeout:20000,maximumAge:0});
};
document.querySelectorAll('.filter-row .chip').forEach(c=>c.onclick=()=>{document.querySelectorAll('.filter-row .chip').forEach(x=>x.classList.remove('active'));c.classList.add('active');if(current.lat!==null)loadNearby(c.dataset.kind);});
window.addEventListener('load',()=>setTimeout(()=>map.invalidateSize(),250));
</script><?php include __DIR__."/partials/assistant.php"; ?>
</body></html>