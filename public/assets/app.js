import { relativeFileTime } from './footage-time.js?v=camera-layout-20261019-1';
import { initializeStorageSetup } from './storage-setup.js?v=storage-20261017-1';
const $=s=>document.querySelector(s), $$=s=>[...document.querySelectorAll(s)];
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
function read(k,fallback){return window.SENTRA_BOOT[k]??fallback}
async function api(url,method,data){const response=await fetch(url,{method,credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content},body:JSON.stringify(data)});let result={};try{result=await response.json()}catch{}if(!response.ok){if(response.status===401||response.status===419)throw Error('Sesi berakhir. Muat ulang halaman dan masuk kembali.');throw Error(result.errors?Object.values(result.errors).flat().join(' '):(result.message||'Penyimpanan gagal. Coba lagi.'))}return result}
const cameras=window.SENTRA_BOOT.cameras;
const permissions=read('permissions',{manage:false,recordings:false});
const publicCamera=read('publicCamera',null);
const publicCameras=read('publicCameras',publicCamera?[publicCamera]:[]);
const gatewayCamera=read('cameraSetup',{});
function timecode(seconds){const n=Math.max(0,Math.floor(Number(seconds)||0));return `${String(Math.floor(n/60)).padStart(2,'0')}:${String(n%60).padStart(2,'0')}`}
function clipDuration(c){return timecode(c.seconds)}
let filter='all',query='';const today=new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Jakarta',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());
let incidents=read('incidents',[]);
const records=read('records',[]);
function archiveLabel(r){if(r?.timeBasis==='file')return `${r.date} · ${r.start} · waktu perubahan file server`;return r?.sourceTime?`${r.date} · ${r.start} · waktu sumber (zona tidak diketahui)`:`${r?.date||today} · ${r?.start||'08.00'} WIB · contoh`}
$('#record-camera').innerHTML='<option value="all">Semua kamera</option>'+cameras.filter(c=>c.online).map(c=>`<option>${esc(c.name)}</option>`).join('');
const titles={live:['Pantauan langsung','Pantauan langsung','Pilih kamera utama dan pantau sumber lainnya dalam satu ruang.'],recordings:['Rekaman','Rekaman','Cari kamera dan tanggal, lalu putar rekamannya.'],backup:['Backup','Backup','Salin, verifikasi, dan uji pemulihan rekaman.'],incidents:['Catatan kejadian','Catatan kejadian','Lihat kejadian yang sudah dicatat dan buka rekaman terkait.'],settings:['Pengaturan','Pengaturan','Ikuti tiga langkah untuk menyiapkan kamera dan backup.']};
let activePage;
let primaryCameraKey = null;
let cameraLayout = 'primary';
function applyCameraLayout() {
    const cards = $$('.live-camera-card');
    if (!cards.some(card => card.dataset.liveKey === primaryCameraKey)) {
        primaryCameraKey = cards[0]?.dataset.liveKey || null;
    }
    $('#camera-grid').classList.toggle('primary-layout', cameraLayout === 'primary');
    $('#camera-grid').classList.toggle('list', cameraLayout === 'list');
    cards.forEach(card => {
        const selected = card.dataset.liveKey === primaryCameraKey;
        card.classList.toggle('is-primary', selected);
        const button = card.querySelector('[data-select-primary]');
        button.textContent = selected ? 'Kamera utama' : 'Utamakan';
        button.setAttribute('aria-pressed', String(selected));
    });
    const grid = $('.live-camera-grid');
    if (grid) grid.style.setProperty('--feed-rows', Math.max(1, cards.length - 1));
    ['primary', 'grid', 'list'].forEach(layout => {
        const button = $('#' + layout + '-view');
        button.classList.toggle('selected', layout === cameraLayout);
        button.setAttribute('aria-pressed', String(layout === cameraLayout));
    });
}
function chooseCameraLayout(layout) { cameraLayout = layout; applyCameraLayout(); }
$('#primary-view').onclick = () => chooseCameraLayout('primary');
function setFocusMode(enabled){document.body.classList.toggle('focus-monitor',enabled);$('#focus-monitor').setAttribute('aria-pressed',String(enabled));$('#focus-monitor').textContent=enabled?'Keluar mode fokus':'Mode fokus'}
$('#focus-monitor').onclick=()=>setFocusMode(!document.body.classList.contains('focus-monitor'));$('#refresh-streams').onclick=()=>{renderCameras();toast('Tayangan dimuat ulang. Status sumber sedang diperiksa.');};
document.addEventListener('keydown',event=>{if(event.key==='Escape'&&!$('#modal').open)setFocusMode(false)});
function closeNavigation(){$('#sidebar').classList.remove('open');$('#mobile-menu').setAttribute('aria-expanded','false');$('#menu-backdrop').hidden=true}
$('#mobile-menu').onclick=()=>{const open=$('#sidebar').classList.toggle('open');$('#mobile-menu').setAttribute('aria-expanded',String(open));$('#menu-backdrop').hidden=!open};$('#menu-backdrop').onclick=closeNavigation;document.addEventListener('keydown',event=>{if(event.key==='Escape')closeNavigation()});
function page(p){if(p==='monitor')p='live';closeNavigation();if(!titles[p]||(['backup','settings'].includes(p)&&!permissions.manage)||(p==='recordings'&&!permissions.recordings))p='live';$$('.page').forEach(x=>x.hidden=x.id!==p+'-page');$$('nav button').forEach(x=>{x.classList.toggle('active',x.dataset.page===p);if(x.dataset.page===p)x.setAttribute('aria-current','page');else x.removeAttribute('aria-current')});if(p!=='live')setFocusMode(false);$('#breadcrumb-title').textContent=titles[p][0];$('#page-title').textContent=titles[p][1];$('#page-subtitle').textContent=titles[p][2];location.hash=p;updateGridPlayback();if(activePage!==p){window.scrollTo({top:0,behavior:"instant"})}activePage=p}
$$('[data-page]').forEach(b=>b.addEventListener('click',()=>page(b.dataset.page)));window.addEventListener('hashchange',()=>page(location.hash.slice(1)));
function tick(){$('#clock').textContent=new Intl.DateTimeFormat('id-ID',{timeZone:'Asia/Jakarta',hour:'2-digit',minute:'2-digit',second:'2-digit',hour12:false}).format(new Date())+' WIB'}tick();setInterval(tick,1000);
function toast(s){$('#toast').textContent=s;$('#toast').classList.add('show');clearTimeout(window.toastTimer);window.toastTimer=setTimeout(()=>$('#toast').classList.remove('show'),4500)}
function stopGridVideo(video){video.pause();if(video.hasAttribute('src')){video.dataset.videoSrc=video.getAttribute('src');video.removeAttribute('src');video.load()}}
function stopGatewayPreview(){ $$('.gateway-preview iframe').forEach(frame=>frame.removeAttribute('src')) }
function updateGatewayPreview(){ $$('.gateway-preview iframe').forEach(frame=>{if(location.hash==='#live'&&!document.hidden&&!$('#modal').open){if(!frame.hasAttribute('src'))frame.src=frame.dataset.src}else frame.removeAttribute('src')}) }
function gatewayUrl(){const url=new URL(gatewayCamera.player_url);url.searchParams.set('autoplay','true');url.searchParams.set('muted','true');url.searchParams.set('controls','false');return url.href}
function openGateway(url=gatewayCamera.player_url,name=gatewayCamera.name){modal('Tayangan kamera · '+name,`<div class="public-player-frame"><iframe src="${esc(url)}" title="Tayangan gateway ${esc(name)}" allow="autoplay; fullscreen" sandbox="allow-scripts allow-same-origin allow-presentation" referrerpolicy="no-referrer" allowfullscreen></iframe></div><p class="help-text">Pastikan gambar bergerak dan waktu kamera sesuai. Halaman terbuka belum membuktikan siaran berjalan. Jika kosong, periksa jaringan, login gateway, izin embed, dan kecocokan HTTP/HTTPS.</p><p class="help-text">Tayangan ini tidak direkam oleh Sentra. File rekaman dari NVR/gateway diatur terpisah pada langkah 2.</p>`)}
function pauseVideos(){stopThumbnailLoading(); $$('video').forEach(v=>{if(v.classList.contains('grid-video'))stopGridVideo(v);else v.pause()});stopPublicPreview();stopGatewayPreview() }
const footagePosters=new Map();
let thumbnailSession;
function stopThumbnailLoading(){thumbnailSession?.abort();thumbnailSession=undefined}
function updateFootagePreviews(){
if(location.hash!=='#live'||document.hidden||$('#modal').open){stopThumbnailLoading();return}
if ($('.footage-section') && !$('.footage-section').open) { stopThumbnailLoading(); return; }
if(thumbnailSession)return;
const videos=$$('.grid-video').filter(v=>!footagePosters.has(v.dataset.clip));
if(!videos.length)return;
const session=new AbortController();thumbnailSession=session;
(async()=>{
for(const video of videos){
if(session.signal.aborted||!video.isConnected)break;
await new Promise(resolve=>{
let timer;
const finish=()=>{clearTimeout(timer);video.removeEventListener('loadeddata',prepare);video.removeEventListener('seeked',capture);video.removeEventListener('error',fail);session.signal.removeEventListener('abort',finish);stopGridVideo(video);resolve()};
const fail=()=>{const message=video.parentElement?.querySelector('.video-error');if(message)message.hidden=false;finish()};
const capture=()=>{try{const canvas=document.createElement('canvas');canvas.width=320;canvas.height=Math.max(1,Math.round(320*video.videoHeight/video.videoWidth));canvas.getContext('2d').drawImage(video,0,0,canvas.width,canvas.height);const poster=canvas.toDataURL('image/jpeg',0.75);footagePosters.set(video.dataset.clip,poster);video.poster=poster}catch{const message=video.parentElement?.querySelector('.video-error');if(message)message.hidden=false}finish()};
const prepare=()=>{if(Number.isFinite(video.duration)&&video.duration>0.2){video.addEventListener('seeked',capture,{once:true});video.currentTime=Math.min(1,video.duration/2)}else capture()};
video.addEventListener('loadeddata',prepare,{once:true});video.addEventListener('error',fail,{once:true});session.signal.addEventListener('abort',finish,{once:true});timer=setTimeout(fail,10000);video.src=video.dataset.videoSrc;video.load();
});
}
if(thumbnailSession===session)thumbnailSession=undefined;
})();
}
function updateGridPlayback(){updateFootagePreviews();updatePublicPreview();updateGatewayPreview() }
let playerEvents;
function modal(title,body){playerEvents?.abort();pauseVideos();$('#modal-title').textContent=title;$('#modal-body').innerHTML=body;if(!$('#modal').open)$('#modal').showModal()}$('#close-modal').onclick=()=>$('#modal').close();$('#modal').addEventListener('close',()=>{playerEvents?.abort();pauseVideos();$('#modal-body').innerHTML='';updateGridPlayback()});document.addEventListener('visibilitychange',()=>{if(document.hidden)pauseVideos();else updateGridPlayback()});$('#modal').addEventListener('click',e=>{if(e.target===$('#modal')){const r=$('#modal').getBoundingClientRect();if(e.clientX<r.left||e.clientX>r.right||e.clientY<r.top||e.clientY>r.bottom)$('#modal').close()}});
function updateFootageTimes(){
$$('[data-footage-time]').forEach(time=>time.textContent=relativeFileTime(time.dataset.footageTime));
}
setInterval(updateFootageTimes,60000);
function renderCameras(){
stopThumbnailLoading();stopPublicPreview();
const matches=c=>`${c.name} ${c.zone}`.toLowerCase().includes(query);
const items=cameras.filter(c=>(filter==='all'||(filter==='available'&&c.online)||(filter==='offline'&&!c.online))&&matches(c));
const footage=items.filter(c=>c.online&&!c.restricted).map(c=>{const record=records.find(r=>cameras[r.cam].id===c.id);return {camera:c,record,updatedAt:record?.fileUpdatedAt||c.fileUpdatedAt||null}}).sort((a,b)=>(Date.parse(b.updatedAt)||0)-(Date.parse(a.updatedAt)||0));
const offline=items.filter(c=>!c.online);
const restrictedSection=items.some(c=>c.restricted&&c.online)?'<p class="form-note">Izin melihat rekaman belum diberikan. Hubungi Administrator IT untuk akses rekaman kamera yang ditugaskan.</p>':'';
const visiblePublic=publicCameras.filter(c=>(filter==='all'||filter==='public')&&`${c.name} ${c.zone}`.toLowerCase().includes(query));
const gatewayCard=gatewayCamera.enabled&&(filter==='all'||filter==='gateway')&&`${gatewayCamera.name} ${gatewayCamera.location}`.toLowerCase().includes(query)?`<article class="camera-card live-camera-card" data-live-key="gateway"><div class="camera-preview gateway-preview"><iframe data-src="${esc(gatewayUrl())}" title="Tayangan gateway ${esc(gatewayCamera.name)}" allow="autoplay; fullscreen" sandbox="allow-scripts allow-same-origin allow-presentation" referrerpolicy="no-referrer" tabindex="-1"></iframe><span class="sample-watermark">Player kamera</span><button class="public-preview-open" data-gateway><span>Perbesar ↗</span></button></div><div class="cam-info"><div><h3>${esc(gatewayCamera.name)}</h3><p>${esc(gatewayCamera.location||'Gateway perusahaan')} · periksa tayangan</p></div><div class="feed-actions"><button data-select-primary="gateway" type="button" aria-pressed="false">Utamakan</button><button data-gateway aria-label="Perbesar kamera">↗</button></div></div></article>`:'';
const publicCard=visiblePublic.map(publicCamera=>`<article class="camera-card live-camera-card public-camera-card" data-live-key="public-${esc(publicCamera.id)}"><div class="camera-preview public-preview"><iframe data-public-preview="${esc(publicCamera.id)}" data-src="${esc(publicPreviewUrl(publicCamera))}" title="Preview live ${esc(publicCamera.sourceName)} · ${esc(publicCamera.name)}" allow="autoplay; fullscreen" sandbox="allow-scripts allow-same-origin allow-presentation" referrerpolicy="no-referrer" tabindex="-1"></iframe><span class="sample-watermark live-label">PUBLIK</span><span data-public-preview-error class="public-preview-error" role="status" hidden></span><button class="public-preview-open" data-public-camera="${esc(publicCamera.id)}" aria-label="Perbesar live ${esc(publicCamera.name)}"><span>Perbesar ↗</span></button></div><div class="cam-info"><div><h3>${esc(publicCamera.name)}</h3><p>${esc(publicCamera.zone)}</p><span class="source-status" data-public-source-status data-state="checking">Memeriksa sumber</span></div><div class="feed-actions"><button data-select-primary="public-${esc(publicCamera.id)}" type="button" aria-pressed="false">Utamakan</button><button data-public-camera="${esc(publicCamera.id)}" aria-label="Detail live ${esc(publicCamera.name)}">↗</button></div></div></article>`).join('');

const footageCards=footage.map(({camera:c,record:r,updatedAt})=>`<article class="camera-card footage-card"><button class="camera-preview" data-camera="${esc(c.id)}" aria-label="Buka footage ${esc(c.name)}">${c.mode==='archive'?'<span class="archive-preview-label">Arsip rekaman</span>':`<video class="grid-video" data-video-src="${esc(c.video)}" poster="${esc(footagePosters.get(c.id)||'')}" data-clip="${esc(c.id)}" muted loop playsinline preload="metadata" aria-label="Rekaman demo ${esc(c.name)}" tabindex="-1"></video>`}<span class="sample-watermark">${c.mode==='archive'?'Arsip':'Demo'}</span><span class="preview-open">Putar ↗</span>${c.mode==='archive'?'':'<span class="video-error" hidden>Preview gagal dimuat. Klik untuk mencoba.</span>'}</button><div class="cam-info"><div><h3>${esc(c.name)}</h3><p class="footage-recency" title="Waktu perubahan file, bukan waktu kejadian kamera">${updatedAt?'File diperbarui · ':''}<time data-footage-time="${esc(updatedAt||'')}" ${updatedAt?`datetime="${esc(updatedAt)}"`:''}>${esc(relativeFileTime(updatedAt))}</time></p></div></div></article>`).join('');
const liveCards=gatewayCard+publicCard;
const footageSection=footage.length?`<details class="camera-section footage-section"${filter==='available'||query?' open':''}><summary><span>Footage &amp; arsip <span class="drawer-count">${footage.length}</span></span><span class="drawer-hint">Rekaman tersimpan · bukan siaran langsung</span><span class="drawer-chevron" aria-hidden="true">⌄</span></summary><div class="footage-grid">${footageCards}</div></details>`:'';
const showLiveEmpty=permissions.manage&&filter==='all'&&!query&&!publicCameras.length&&!gatewayCamera.enabled;
const liveSection=liveCards||showLiveEmpty?`<section class="camera-section livestream-section" aria-labelledby="livestream-heading"><div class="camera-section-heading"><h2 id="livestream-heading">Tayangan langsung</h2><span>${visiblePublic.length+(gatewayCard?1:0)} sumber ditampilkan</span></div><div class="live-camera-grid">${liveCards||'<div class="live-empty"><strong>Belum ada livestream yang terhubung</strong><p>Hubungkan halaman player kamera melalui Pengaturan.</p><button class="secondary" data-camera-settings>Atur kamera</button></div>'}</div></section>`:'';
const offlineSection=offline.length?`<section class="camera-section offline-section" aria-labelledby="offline-heading"><div class="camera-section-heading"><h2 id="offline-heading">Kamera offline</h2></div><div class="offline-camera-list">${offline.map(c=>`<button class="offline-camera-item" data-camera="${esc(c.id)}"><span class="offline-dot" aria-hidden="true"></span><span>${esc(c.name)}</span><small>${esc(c.zone)} · status contoh</small><span aria-hidden="true">↗</span></button>`).join('')}</div></section>`:'';
$('#visible-camera-count').textContent=(footage.length+offline.length+visiblePublic.length+(gatewayCard?1:0))+' tayangan ditampilkan';
$('#camera-grid').innerHTML=liveSection+restrictedSection+footageSection+offlineSection||'<div class="camera-empty-state"><span class="empty-state-symbol" aria-hidden="true">⌕</span><h3>Tidak ada tayangan yang sesuai</h3><p>Coba kata pencarian lain atau tampilkan semua sumber yang dapat Anda akses.</p><button class="secondary" id="reset-camera-filter">Reset pencarian</button></div>';
const resetFilter=$('#reset-camera-filter');if(resetFilter)resetFilter.onclick=()=>{query='';filter='all';$('#camera-search').value='';$$('#camera-tabs button').forEach(b=>{b.classList.toggle('selected',b.dataset.filter==='all');b.setAttribute('aria-pressed',String(b.dataset.filter==='all'))});renderCameras()};
$$('[data-camera]').forEach(b=>b.onclick=()=>cameraDetail(b.dataset.camera));$$('[data-public-camera]').forEach(b=>b.onclick=()=>openPublicCamera(b.dataset.publicCamera));$$('[data-gateway]').forEach(b=>b.onclick=()=>openGateway());$$('[data-camera-settings]').forEach(b=>b.onclick=()=>page('settings'));
$$('[data-select-primary]').forEach(button => button.onclick = () => {
    primaryCameraKey = button.dataset.selectPrimary;
    chooseCameraLayout('primary');
});
applyCameraLayout();
const footageDrawer = $('.footage-section');
if (footageDrawer) footageDrawer.addEventListener('toggle', updateGridPlayback);
$$('.grid-video').forEach(v=>{v.muted=true;v.addEventListener('loadedmetadata',()=>{const c=cameras.find(c=>c.id===v.dataset.clip);if(Number.isFinite(v.duration)){c.seconds=v.duration;renderRecords()}});v.addEventListener('error',()=>{v.parentElement.querySelector('.video-error').hidden=false})});updateGridPlayback()
}

function streamAgeLabel(result) {
    if (result.ageSeconds === null || result.ageSeconds === undefined) return 'Umur stream belum terverifikasi';
    const age = result.ageSeconds;
    return 'Umur segmen ' + (age < 60 ? age + ' dtk' : Math.floor(age / 60) + ' mnt ' + age % 60 + ' dtk');
}
const publicPreviewSessions=new Map();
function publicPreviewUrl(camera){
const url=new URL(camera.embedUrl);
url.searchParams.set('autoplay','true');url.searchParams.set('muted','true');url.searchParams.set('controls','false');url.searchParams.set('playsinline','true');
return url.href;
}
function stopPublicPreview(){
publicPreviewSessions.forEach(session=>session.abort());publicPreviewSessions.clear();
$$('[data-public-preview]').forEach(frame=>frame.removeAttribute('src'));
}
function updatePublicPreview(){
if(location.hash!=='#live'||document.hidden||$('#modal').open){stopPublicPreview();return}
$$('[data-public-preview]').forEach(frame=>{
const camera=publicCameras.find(c=>c.id===frame.dataset.publicPreview);
if(!camera||publicPreviewSessions.get(camera.id)?.frame===frame)return;
const session=new AbortController();session.frame=frame;publicPreviewSessions.set(camera.id,session);
frame.src=frame.dataset.src;
let checking=false,needsRetry=false;
const card=frame.closest('article');
const error=card.querySelector('[data-public-preview-error]');
const status=card.querySelector('[data-public-source-status]');
function showSourceState(state,label){card.dataset.sourceState=state;status.dataset.state=state;status.textContent=label;}
async function checkPreviewSource(){
if(checking||session.signal.aborted)return;checking=true;
try{
const response=await fetch(camera.statusUrl,{credentials:'same-origin',headers:{Accept:'application/json'},cache:'no-store',signal:session.signal});
if(!response.ok)throw Error('Status sumber belum dapat diperiksa. Buka pemutar untuk mencoba lagi.');
const result=await response.json();
if(result.status==='available'){
showSourceState('available',streamAgeLabel(result));error.hidden=true;if(needsRetry||!frame.hasAttribute('src'))frame.src=frame.dataset.src;needsRetry=false;
}else{
showSourceState(result.status==='stale'?'stale':'unavailable',result.status==='stale'?(result.withinTolerance===false?'Umur stream ≥ 4 menit':'Pembaruan tertunda'):'Sumber tidak tersedia');needsRetry=true;error.textContent=result.status==='stale'?(result.withinTolerance===false?'Stream melewati batas 4 menit. Klik untuk memeriksa sumber.':'Pembaruan tayangan tertunda. Klik untuk memeriksa sumber.'):'Sumber belum tersedia. Klik tayangan untuk mencoba kembali.';error.hidden=false;
}
}catch(problem){if(!session.signal.aborted){showSourceState('unknown','Status belum terverifikasi');needsRetry=true;error.textContent=problem.message;error.hidden=false}}
finally{checking=false}
}
const timer=setInterval(checkPreviewSource,30000);session.signal.addEventListener('abort',()=>clearInterval(timer),{once:true});checkPreviewSource();
});
}

function openPublicCamera(id=publicCameras[0]?.id){
const publicCamera=publicCameras.find(camera=>camera.id===id);
if(!publicCamera)return;
modal('Live publik · '+publicCamera.name,`<div class="public-player-frame"><iframe id="public-player" src="${esc(publicCamera.embedUrl)}" title="Live ${esc(publicCamera.sourceName)} · ${esc(publicCamera.name)}" allow="autoplay; fullscreen" sandbox="allow-scripts allow-same-origin allow-presentation" referrerpolicy="no-referrer" allowfullscreen></iframe></div><div class="public-source-status"><p id="public-status" role="status">Memeriksa respons sumber…</p><button id="retry-public" class="secondary">Coba lagi</button></div><p class="help-text">Sumber: <a href="${esc(publicCamera.source)}" target="_blank" rel="noopener">${esc(publicCamera.sourceName)} ↗</a> · Zona waktu lokasi: ${esc(publicCamera.timezone)}. Batas umur stream: kurang dari 4 menit.</p><p class="help-text">Siaran publik ini belum direkam. Playback dan penanda posisi tersedia pada rekaman demo, bukan pada siaran ini.</p><p class="help-text">Jika video tidak tampil meskipun sumber merespons, coba lagi atau buka situs sumber.</p>`);
playerEvents=new AbortController();const signal=playerEvents.signal;let checking=false;
const frame=$('#public-player'),status=$('#public-status'),retry=$('#retry-public');
async function checkSource(reload=false){
if(checking||signal.aborted||document.hidden)return;
checking=true;retry.disabled=true;
try{
const response=await fetch(publicCamera.statusUrl,{credentials:'same-origin',headers:{Accept:'application/json'},cache:'no-store',signal});
if(!response.ok)throw Error(response.status===401||response.status===419?'Sesi berakhir. Muat ulang halaman dan masuk kembali.':'Status sumber belum dapat diperiksa.');
const result=await response.json();
const labels={available:'Sumber live merespons',stale:'Siaran belum memperbarui data. Coba lagi.',unavailable:'Sumber live tidak merespons. Coba lagi.'};
const checked=new Date(result.checkedAt).toLocaleTimeString('id-ID',{timeZone:'Asia/Jakarta',hour:'2-digit',minute:'2-digit',second:'2-digit'});
status.textContent=(labels[result.status]||'Status sumber belum diketahui.')+' · '+streamAgeLabel(result)+' · Dicek '+checked+' WIB';
status.dataset.state=result.status;
if(result.status==='available'){
if(reload||frame.getAttribute('src')==='about:blank')frame.src=publicCamera.embedUrl;
}else{frame.src='about:blank'}
}catch(error){if(!signal.aborted){status.textContent=error.message;status.dataset.state='unavailable';frame.src='about:blank'}}
finally{checking=false;if(!signal.aborted)retry.disabled=false}
}
retry.onclick=()=>checkSource(true);const timer=setInterval(()=>checkSource(),15000);signal.addEventListener('abort',()=>clearInterval(timer),{once:true});checkSource();
}

function cameraDetail(id){const c=cameras.find(c=>c.id===id);if(!c)return;if(c.restricted){toast('Akses rekaman belum diberikan. Hubungi Administrator IT.');return}if(!c.online&&!permissions.manage){toast('Kamera ini belum tersedia. Hubungi Administrator IT.');return}if(c.mode==='archive'&&!records.some(r=>cameras[r.cam].id===id)){toast('Belum ada arsip. Jalankan Backup sekarang untuk membaca folder rekaman.');return}if(c.online){openPlayer(c,records.find(r=>cameras[r.cam].id===id));return}modal(c.name,`<div class="warning"><span>ⓘ</span><div><strong>Contoh kamera offline</strong><p>Periksa sumber daya dan koneksi jaringan pada implementasi nyata.</p></div></div><div class="modal-actions"><button class="secondary" id="detail-connection">Atur koneksi</button></div>`);$('#detail-connection').onclick=()=>{$('#modal').close();page('settings')}}
function openPlayer(c,r,startAt=0){
if(r?.video)c={...c,video:r.video,mode:'archive',seconds:r.seconds||0};
const isArchive=c.mode==='archive';
const sourceDetails=isArchive?'<p class="help-text">Salinan MP4 dari folder sumber. File backup diperiksa sebelum disajikan. Waktu file belum tentu sama dengan waktu kamera. Retensi dapat menghapus salinan tanpa catatan kejadian.</p>':`<details class="source-details"><summary>Sumber dan informasi rekaman</summary><p class="source-credit">Footage uji dari <a href="${esc(c.source)}" target="_blank" rel="noopener">${esc(c.provider||'Mixkit')} · ${esc(c.sourceTitle)} ↗</a>. <a href="${esc(c.license||'https://mixkit.co/license/#videoFree')}" target="_blank" rel="noopener">Lisensi ↗</a>. ${esc(c.changes||'Ilustrasi lokasi, bukan CCTV perusahaan.')}</p><button class="secondary" id="export-record">Unduh informasi rekaman</button></details>`;

modal((isArchive?'Salinan rekaman · ':'Rekaman demo · ')+c.name,`<div class="player-frame"><video id="footage-player" src="${esc(c.video)}" controls playsinline preload="metadata" aria-label="Pemutar rekaman demo ${esc(c.name)}"></video><span class="player-label">${isArchive?'SALINAN REKAMAN · BUKAN LIVE':'REKAMAN DEMO · BUKAN LIVE'}</span></div><p id="player-state" class="muted" aria-live="polite">Memuat rekaman…</p><div class="playback-controls"><button class="secondary" id="skip-back">↶ 5 detik</button><button class="secondary" id="skip-forward">5 detik ↷</button><label>Kecepatan<select id="playback-speed"><option value="0.5">0,5×</option><option value="1" selected>1×</option><option value="1.5">1,5×</option><option value="2">2×</option></select></label><label class="loop-control"><input id="playback-loop" type="checkbox"> Ulangi</label></div><div class="clip-caption"><span>${esc(archiveLabel(r))}</span><span>Durasi klip: <b id="clip-duration">${clipDuration(c)}</b></span></div>${sourceDetails}<div class="modal-actions"><button class="primary" id="mark-incident">Catat kejadian pada <span id="mark-time">00:00</span></button></div><p class="player-note">Catatan menyimpan posisi rekaman agar mudah dibuka kembali.</p>`);
const v=$('#footage-player');playerEvents=new AbortController();
const on=(event,fn)=>v.addEventListener(event,fn,{signal:playerEvents.signal});let failed=false;const sync=()=>{$('#mark-time').textContent=timecode(v.currentTime)};
on('loadedmetadata',()=>{c.seconds=v.duration;if(r)r.seconds=v.duration;$('#clip-duration').textContent=clipDuration(c);v.currentTime=Math.min(Math.max(0,startAt),Math.max(0,v.duration-.1));sync();renderRecords();$('#player-state').textContent='Siap diputar · gunakan kontrol video untuk menggeser waktu.';v.play().catch(()=>{$('#player-state').textContent='Tekan tombol putar untuk memulai rekaman demo.'})});
on('timeupdate',sync);on('playing',()=>{failed=false;$('#player-state').textContent=isArchive?'Memutar salinan rekaman · bukan siaran langsung.':'Memutar rekaman demo · bukan siaran langsung.'});on('pause',()=>{if(!failed)$('#player-state').textContent='Dijeda pada '+timecode(v.currentTime)});on('ended',()=>{$('#player-state').textContent='Rekaman selesai. Geser ke awal atau aktifkan Ulangi.'});on('error',()=>{failed=true;$('#player-state').textContent='Video gagal dimuat. Tutup dan buka kembali pemutar untuk mencoba lagi.';$('#mark-incident').disabled=true});
$('#skip-back').onclick=()=>{v.currentTime=Math.max(0,v.currentTime-5);sync()};$('#skip-forward').onclick=()=>{v.currentTime=Math.min(Number.isFinite(v.duration)?v.duration:0,v.currentTime+5);sync()};$('#playback-speed').onchange=e=>{v.playbackRate=Number(e.target.value)};$('#playback-loop').onchange=e=>{v.loop=e.target.checked};
$('#mark-incident').onclick=()=>{const second=v.currentTime;v.pause();incidentForm(c.name,r?.id||'',{cameraId:c.id,second})};if($('#export-record'))$('#export-record').onclick=()=>download({mode:'rekaman-demo',record:r?.id,camera:c.name,archiveDate:r?.date,archiveTime:r?.start,timeBasis:r?.sourceTime?'source-timezone-unspecified':'example-WIB',attribution:c.sourceTitle,license:c.license||'https://mixkit.co/license/#videoFree',sourceFile:c.sourceFile,changes:c.changes,clipDurationSeconds:v.duration,positionSeconds:v.currentTime,source:c.source,live:false},(r?.id||c.id)+'-metadata-demo.json');
}
$$('#camera-tabs button').forEach(b=>b.onclick=()=>{filter=b.dataset.filter;$$('#camera-tabs button').forEach(x=>{x.classList.toggle('selected',x===b);x.setAttribute('aria-pressed',String(x===b))});renderCameras()});$('#camera-search').oninput=e=>{query=e.target.value.toLowerCase();renderCameras()};$('#grid-view').onclick=()=>chooseCameraLayout('grid');$('#list-view').onclick=()=>chooseCameraLayout('list');
function renderRecords(){const name=$('#record-camera').value,date=$('#record-date').value;const rows=records.filter(r=>(name==='all'||cameras[r.cam].name===name)&&(!date||date===r.date));$('#record-rows').innerHTML=rows.map(r=>`<tr><td><strong>${esc(cameras[r.cam].name)}</strong></td><td><time datetime="${esc(r.date)}">${esc(r.date)}</time></td><td>${esc(r.start)}<br><small>${r.timeBasis==='file'?'Waktu file server':r.sourceTime?'Waktu sumber':'WIB · contoh'}</small></td><td>${r.seconds?timecode(r.seconds):cameras[r.cam].mode==='archive'?'Lihat pemutar':clipDuration(cameras[r.cam])}</td><td>${incidents.some(i=>i.record===r.id)?'<span class="status-badge">Ada catatan</span>':'—'}</td><td><button class="table-action" data-record="${esc(r.id)}">Putar</button></td></tr>`).join('')||'<tr><td colspan="6" class="empty">Rekaman tidak ditemukan. Ubah filter kamera atau tanggal.</td></tr>';$$('[data-record]').forEach(b=>b.onclick=()=>{const r=records.find(r=>r.id===b.dataset.record);openPlayer(cameras[r.cam],r)})}
$('#record-camera').onchange=renderRecords;$('#record-date').onchange=renderRecords;$('#reset-records').onclick=()=>{$('#record-camera').value='all';$('#record-date').value='';renderRecords()};
function download(obj,name){const url=URL.createObjectURL(new Blob([JSON.stringify(obj,null,2)],{type:'application/json'}));const a=document.createElement('a');a.href=url;a.download=name;a.click();setTimeout(()=>URL.revokeObjectURL(url),1000);toast('Metadata demo diunduh. Tidak memuat file video.')}
function renderIncidents(){$('#incident-count').textContent=incidents.length;$('#summary-incident-count').textContent=incidents.length;$('#recent-incidents').innerHTML=incidents.slice(0,3).map(i=>`<article class="activity"><span class="activity-dot" aria-hidden="true"></span><div><strong>${esc(i.title)}</strong><p>${esc(i.camera)}</p><time>${esc(i.date)}</time></div></article>`).join('')||'<p class="rail-empty">Belum ada catatan kejadian.</p>';$('#incident-list').innerHTML=incidents.map((i,n)=>`<article class="incident-row"><div><h3>${esc(i.title)}</h3><p>${esc(i.id)} · ${esc(i.camera)} · ${esc(i.date)}${i.clip?' · Posisi '+timecode(i.clip.second):''}</p><p>${esc(i.note)}</p></div><div class="incident-actions">${i.clip?(records.some(r=>r.id===i.record&&cameras[r.cam].id===i.clip.cameraId)?`<button class="table-action" data-replay="${n}">▶ Buka ${timecode(i.clip.second)}</button>`:'<span class="sample-label">Footage sebelumnya</span>'):''}${i.protected?'<span class="saved-note">Tersimpan</span>':`<button class="table-action" data-incident="${n}">Lindungi catatan</button>`}</div></article>`).join('')||'<p class="empty">Belum ada catatan insiden.</p>';$$('[data-incident]').forEach(b=>b.onclick=async()=>{const i=incidents[Number(b.dataset.incident)];if(i.protected){toast('Catatan sudah tersimpan. Perlindungan file video memerlukan server CCTV.');return}try{await api(window.SENTRA_BOOT.urls.protect.replace('__ID__',i.dbId),'PATCH',{});i.protected=true;renderIncidents();toast('Penandaan tersimpan di database.')}catch(error){toast(error.message)}});$$('[data-replay]').forEach(b=>b.onclick=()=>{const i=incidents[Number(b.dataset.replay)];const c=cameras.find(c=>c.id===i.clip?.cameraId&&c.online);const r=records.find(r=>r.id===i.record&&cameras[r.cam].id===c?.id);if(c&&r)openPlayer(c,r,Number(i.clip.second)||0);else toast('Footage sebelumnya sudah diganti. Catatan insiden tetap tersimpan.')})}
function incidentForm(camera='',record='',clip=null){if(!cameras.length){toast('Belum ada kamera yang ditugaskan untuk pencatatan kejadian. Hubungi Administrator IT.');return}modal('Catat kejadian',`<form id="incident-form">${clip?`<div class="form-note">Penanda rekaman demo: <strong>${timecode(clip.second)}</strong>. Posisi ini tersimpan bersama catatan.</div>`:''}<label>Judul kejadian<input name="title" required maxlength="120" placeholder="Contoh: aktivitas di area penyeberangan"></label><label>Kamera<select name="camera" ${clip?'disabled':''}>${cameras.map(c=>`<option ${c.name===camera?'selected':''}>${esc(c.name)}</option>`).join('')}</select></label><label>Tanggal kejadian<input name="date" type="date" value="${esc(records.find(r=>r.id===record)?.date||today)}" required></label><label>Catatan<textarea name="note" rows="3" maxlength="1000" placeholder="Tambahkan waktu dan detail kejadian">${record?'Referensi rekaman: '+esc(record):''}</textarea></label><div class="form-note">Simpan informasi yang diperlukan untuk peninjauan. File video belum dicadangkan pada mode demo.</div><button class="primary">Simpan catatan</button></form>`);$('#incident-form').onsubmit=async e=>{e.preventDefault();const d=Object.fromEntries(new FormData(e.target));const b=e.target.querySelector('button');b.disabled=true;let created;try{created=await api(window.SENTRA_BOOT.urls.incidents,'POST',{...d,camera:clip?camera:d.camera,record,clip})}catch(error){toast(error.message);b.disabled=false;return}incidents=[created,...incidents];renderIncidents();renderRecords();$('#modal').close();page('incidents');toast('Catatan insiden dan posisi rekaman tersimpan di database.')};$('#incident-form input').focus()}
$('#new-incident').onclick=()=>incidentForm();$('#quick-incident').onclick=()=>incidentForm();$('#notification').onclick=()=>modal('Status sistem',`<p>${gatewayCamera.enabled?'Halaman player kamera dikonfigurasi. Pastikan tayangan bergerak.':'Kamera perusahaan belum terhubung. Video lokal dan siaran publik tetap untuk uji.'}</p><p>Status backup dan uji pemulihan dapat dilihat pada menu Backup. Pengaturan sumber tersedia dalam tiga langkah.</p>`);
if(permissions.manage)initializeStorageSetup({boot:window.SENTRA_BOOT,api,esc,toast,preview:(url,name)=>openGateway(url,name),play:archive=>{
const camera=cameras.find(c=>c.id===archive.cameraId)||{id:archive.cameraId,name:archive.name,mode:'archive',seconds:0};
const record=records.find(r=>r.id===archive.record);openPlayer({...camera,mode:'archive',video:archive.playUrl},record);
}});
renderCameras();renderRecords();renderIncidents();page(location.hash.slice(1)||'live');
