<?php
require_once __DIR__ . '/config/database.php';

$pdo = db();

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function redirect()
{
    header('Location: index.php');
    exit;
}

$flash = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'save') {
            $id = (int) ($_POST['id'] ?? 0);
            $nama = trim($_POST['nama'] ?? '');
            $jenis = trim($_POST['jenis'] ?? '');
            $kecamatan = trim($_POST['kecamatan'] ?? '');
            $alamat = trim($_POST['alamat'] ?? '');
            $lat = filter_var($_POST['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
            $lng = filter_var($_POST['longitude'] ?? null, FILTER_VALIDATE_FLOAT);

            $jenisValid = in_array(
                $jenis,
                ['Puskesmas', 'Rumah Sakit', 'Klinik'],
                true
            );

            $koordinatValid = (
                $lat !== false &&
                $lng !== false &&
                $lat >= -90 && $lat <= 90 &&
                $lng >= -180 && $lng <= 180
            );

            if ($nama === '' || !$jenisValid || $kecamatan === '' || !$koordinatValid) {
                throw new RuntimeException('Periksa kembali isian dan koordinat.');
            }

            if ($id > 0) {
                $query = $pdo->prepare(
                    'UPDATE fasilitas_kesehatan
                     SET nama = ?, jenis = ?, kecamatan = ?, alamat = ?,
                         latitude = ?, longitude = ?
                     WHERE id = ?'
                );

                $query->execute([
                    $nama, $jenis, $kecamatan, $alamat, $lat, $lng, $id
                ]);

                $flash = 'Data fasilitas berhasil diperbarui.';
            } else {
                $query = $pdo->prepare(
                    'INSERT INTO fasilitas_kesehatan
                     (nama, jenis, kecamatan, alamat, latitude, longitude,
                      sumber_koordinat, tahun_data)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );

                $query->execute([
                    $nama,
                    $jenis,
                    $kecamatan,
                    $alamat,
                    $lat,
                    $lng,
                    'Diinput melalui WebGIS',
                    date('Y')
                ]);

                $flash = 'Data fasilitas berhasil ditambahkan.';
            }

            session_start();
            $_SESSION['flash'] = $flash;
            redirect();

        } elseif ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);

            $query = $pdo->prepare(
                'DELETE FROM fasilitas_kesehatan WHERE id = ?'
            );
            $query->execute([$id]);

            session_start();
            $_SESSION['flash'] = 'Data fasilitas berhasil dihapus.';
            redirect();
        }

    } catch (Throwable $exception) {
        $flash = 'Gagal menyimpan data: ' . $exception->getMessage();
    }
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!empty($_SESSION['flash'])) {
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
}

$rows = $pdo->query(
    'SELECT * FROM fasilitas_kesehatan ORDER BY jenis, nama'
)->fetchAll();

$stats = $pdo->query(
    'SELECT jenis, COUNT(*) AS jumlah
     FROM fasilitas_kesehatan
     GROUP BY jenis
     ORDER BY jenis'
)->fetchAll();

$colors = [
    'Puskesmas' => '#24966c',
    'Rumah Sakit' => '#d94b4b',
    'Klinik' => '#e59a32',
];
?>
<!doctype html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width,initial-scale=1">
        <title>WebGIS Fasilitas Kesehatan Kabupaten Cilacap</title>
        <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
        <style>
            * {
            box-sizing:border-box;
            }
            body {
            margin:0;
            font-family:Arial,sans-serif;
            color:#23313b;
            background:#f3f6f8;
            }
            header {
            background:#145b55;
            color:white;
            padding:18px 22px;
            }
            header h1 {
            font-size:20px;
            margin:0 0 5px;
            }
            header p {
            font-size:12px;
            margin:0;
            color:#d9eeeb;
            }
            main {
            display:grid;
            grid-template-columns:310px 1fr;
            height:calc(100vh - 70px);
            }
            aside {
            padding:16px;
            overflow:auto;
            background:white;
            border-right:1px solid #dce5e8;
            }
            #map {
            height:100%;
            min-height:500px;
            }
            .cards {
            display:grid;
            grid-template-columns:repeat(2,1fr);
            gap:8px;
            margin-bottom:18px;
            }
            .card {
            padding:12px;
            border:1px solid #dfe7e9;
            border-radius:9px;
            }
            .card b {
            font-size:23px;
            color:#145b55;
            display:block;
            }
            .card span {
            font-size:11px;
            color:#64757d;
            }
            h2 {
            font-size:15px;
            margin:15px 0 10px;
            }
            .filters label {
            display:block;
            font-size:13px;
            margin:9px 0;
            }
            .item {
            border-bottom:1px solid #e8edef;
            padding:10px 0;
            font-size:12px;
            }
            .item b {
            display:block;
            font-size:13px;
            margin-bottom:4px;
            }
            .muted {
            font-size:11px;
            color:#687b83;
            line-height:1.5;
            }
            button {
            border:0;
            border-radius:6px;
            padding:9px 12px;
            background:#145b55;
            color:white;
            cursor:pointer;
            margin:4px 3px 4px 0;
            }
            button.alt {
            background:#e5efee;
            color:#145b55;
            }
            .legend {
            font-size:12px;
            line-height:1.9;
            }
            .dot {
            display:inline-block;
            width:10px;
            height:10px;
            border-radius:50%;
            margin-right:7px;
            }
            .table-wrap {
            padding:18px;
            background:#fff;
            border-top:1px solid #dce5e8;
            overflow:auto;
            }
            .table-wrap h2 {
            margin-top:0;
            }
            .toolbar {
            display:flex;
            gap:8px;
            flex-wrap:wrap;
            align-items:center;
            margin-bottom:10px;
            }
            .toolbar input {
            padding:9px;
            border:1px solid #ccd8dc;
            border-radius:6px;
            min-width:220px;
            }
            .data-table {
            width:100%;
            border-collapse:collapse;
            font-size:12px;
            white-space:nowrap;
            }
            .data-table th,.data-table td {
            padding:10px;
            border-bottom:1px solid #e6ecee;
            text-align:left;
            }
            .data-table th {
            background:#f0f5f4;
            color:#345;
            }
            .small-btn {
            padding:6px 9px;
            font-size:11px;
            margin:0 3px 0 0;
            }
            .danger {
            background:#b94343;
            }
            .notice {
            margin:12px 0;
            padding:10px 12px;
            border-radius:6px;
            background:#e8f4ee;
            color:#176044;
            font-size:13px;
            }
            .modal {
            display:none;
            position:fixed;
            inset:0;
            background:#0008;
            z-index:2000;
            align-items:center;
            justify-content:center;
            padding:16px;
            }
            .modal.open {
            display:flex;
            }
            .modal-box {
            background:white;
            border-radius:10px;
            padding:20px;
            width:min(560px,100%);
            max-height:90vh;
            overflow:auto;
            }
            .form-grid {
            display:grid;
            grid-template-columns:1fr 1fr;
            gap:10px;
            }
            .form-grid label {
            font-size:12px;
            color:#465;
            display:block;
            }
            .form-grid input,.form-grid select {
            width:100%;
            padding:9px;
            margin-top:5px;
            border:1px solid #ccd8dc;
            border-radius:6px;
            }
            .form-grid .full {
            grid-column:1/-1;
            }
            .close {
            float:right;
            background:#e5efee;
            color:#145b55;
            }
@media(max-width:750px) {
            main{grid-template-columns:1fr;
            grid-template-rows:auto 1fr;
            height:auto;
            }
            aside {
            max-height:42vh;
            }
            #map {
            height:58vh;
            }
        </style>
</head>
<body>
    <header>
        <h1>WEBGIS PERSEBARAN FASILITAS KESEHATAN</h1>
        <p>Kabupaten Cilacap, Jawa Tengah | Acara 10 — LeafletJS, PHP, dan MySQL</p>
    </header>
<main>
    <aside>
        <div class="cards">
            <div class="card">
                <b>
                    <?=count($rows)?>
                </b>
            <span>Data fasilitas berkoordinat</span>
        </div>
    <div class="card">
        <b>
            <?=count($stats)?>
        </b>
    <span>Jenis fasilitas</span>
</div>
</div>
<h2>Filter Jenis Fasilitas</h2>
<div class="filters">
    <?php foreach($stats as $st): ?>
    <label>
        <input type="checkbox" class="filter" value="<?=e($st['jenis'])?>" checked>
        <?=e($st['jenis'])?> (<?=$st['jumlah']?>)</label>
    <?php endforeach; ?>
</div>
<h2>Legenda</h2>
<div class="legend">
    <?php foreach($stats as $st): ?>
    <div>
        <span class="dot" style="background:<?=e($colors[$st['jenis']]??'#666')?>">
        </span>
    <?=e($st['jenis'])?>
</div>
<?php endforeach; ?>
</div>
<h2>Pengukuran Jarak</h2>
<button id="measure">Mulai ukur jarak</button>
<button class="alt" id="clear">Hapus ukuran</button>
<button class="alt" id="home">Tampilan awal</button>
<p id="measureInfo" class="muted">Klik Mulai ukur, lalu pilih beberapa titik pada peta.</p>
</aside>
<section>
    <div id="map">
    </div>
</section>
</main>
<section class="table-wrap">
    <h2>Tabel Data Fasilitas Kesehatan</h2>
    <?php if($flash): ?>
    <div class="notice">
        <?=e($flash)?>
    </div>
<?php endif; ?>
<div class="toolbar">
    <input id="tableSearch" type="search" placeholder="Cari nama, jenis, atau kecamatan...">
    <button id="addData">+ Tambah Data</button>
</div>
<table class="data-table" id="facilityTable">
    <thead>
        <tr>
            <th>No.</th>
            <th>Nama Fasilitas</th>
            <th>Jenis</th>
            <th>Kecamatan</th>
            <th>Latitude</th>
            <th>Longitude</th>
            <th>Tahun</th>
            <th>Aksi</th>
        </tr>
</thead>
<tbody>
    <?php foreach($rows as $i=>$r): ?>
    <tr data-id="<?=e($r['id'])?>" data-type="<?=e($r['jenis'])?>">
        <td>
            <?=$i+1?>
        </td>
    <td>
        <?=e($r['nama'])?>
    </td>
<td>
    <?=e($r['jenis'])?>
</td>
<td>
    <?=e($r['kecamatan'])?>
</td>
<td>
    <?=e($r['latitude'])?>
</td>
<td>
    <?=e($r['longitude'])?>
</td>
<td>
    <?=e($r['tahun_data'])?>
</td>
<td>
    <button class="small-btn edit-btn" data-record='<?=e(json_encode($r,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))?>'>Edit</button>
    <form method="post" style="display:inline" onsubmit="return confirm('Yakin ingin menghapus data ini?')">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" value="<?=e($r['id'])?>">
        <button class="small-btn danger">Hapus</button>
    </form>
</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</section>
<div class="modal" id="editModal">
    <div class="modal-box">
        <button class="close" id="closeModal">Tutup</button>
        <h2 id="modalTitle">Edit Fasilitas</h2>
        <form method="post" id="facilityForm">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" id="f_id">
            <div class="form-grid">
                <label class="full">Nama fasilitas<input name="nama" id="f_nama" required maxlength="150">
                </label>
            <label>Jenis<select name="jenis" id="f_jenis" required>
                    <option>Puskesmas</option>
                    <option>Rumah Sakit</option>
                    <option>Klinik</option>
                </select>
        </label>
    <label>Kecamatan<input name="kecamatan" id="f_kecamatan" required>
    </label>
<label class="full">Alamat/keterangan<input name="alamat" id="f_alamat">
</label>
<label>Latitude<input type="number" step="any" min="-90" max="90" name="latitude" id="f_latitude" required>
</label>
<label>Longitude<input type="number" step="any" min="-180" max="180" name="longitude" id="f_longitude" required>
</label>
</div>
<p style="text-align:right;margin-bottom:0">
    <button type="submit">Simpan Data</button>
</p>
</form>
</div>
</div>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js">
</script>
<script>
const data=<?=json_encode($rows,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)?>;
const types=<?=json_encode(array_column($stats,'jenis'),JSON_UNESCAPED_UNICODE)?>;
const colors=<?=json_encode($colors,JSON_UNESCAPED_UNICODE)?>;
const map=L.map('map').setView([-7.55,109.05],9);
const imagery=L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',{attribution:'Tiles © Esri',maxZoom:19});
const osm=L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{attribution:'© OpenStreetMap contributors',maxZoom:19});
osm.addTo(map);
const layers={},markerById={};
types.forEach(t=>layers[t]=L.layerGroup().addTo(map));
function safe(s){return String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));}
data.forEach(p=>{
 const color=colors[p.jenis]||'#555';
 const m=L.circleMarker([Number(p.latitude),Number(p.longitude)],{radius:8,color:color,fillColor:color,fillOpacity:.88,weight:2});
 m.bindPopup('<b>'+safe(p.nama)+'</b><br>'+safe(p.jenis)+'<br>'+safe(p.alamat)+'<br>'+safe(p.kecamatan)+'<br><small>Koordinat: '+p.latitude+', '+p.longitude+'</small><br><small>Sumber: '+safe(p.sumber_koordinat)+'</small>');
 m.addTo(layers[p.jenis]);markerById[p.id]=m;
});
document.querySelectorAll('.filter').forEach(x=>x.addEventListener('change',()=>{
 const l=layers[x.value]; if(x.checked)map.addLayer(l);else map.removeLayer(l);
 applyTableFilters();
}));
const overlays={};types.forEach(t=>overlays[t]=layers[t]);
L.control.layers({'OpenStreetMap':osm,'Esri Imagery':imagery},overlays,{collapsed:false}).addTo(map);

L.control.scale({position:'bottomright',metric:true,imperial:false}).addTo(map);
const bounds=data.map(p=>[Number(p.latitude),Number(p.longitude)]);if(bounds.length)map.fitBounds(bounds,{padding:[35,35]});
document.getElementById('home').onclick=()=>{if(bounds.length)map.fitBounds(bounds,{padding:[35,35]});};
let active=false,pts=[],line=null,marks=[];
document.getElementById('measure').onclick=()=>{active=!active;document.getElementById('measureInfo').textContent=active?'Mode ukur aktif. Klik titik-titik pada peta.':'Mode ukur dijeda.';};
map.on('click',e=>{if(!active)return;pts.push(e.latlng);marks.push(L.circleMarker(e.latlng,{radius:5,color:'#ef8b2c'}).addTo(map));if(line)map.removeLayer(line);if(pts.length>1){line=L.polyline(pts,{color:'#ef8b2c',dashArray:'5 5'}).addTo(map);let d=0;for(let i=1;i<pts.length;i++)d+=pts[i-1].distanceTo(pts[i]);document.getElementById('measureInfo').textContent='Jarak: '+(d>=1000?(d/1000).toFixed(2)+' km':d.toFixed(1)+' m');}});
document.getElementById('clear').onclick=()=>{pts=[];marks.forEach(m=>map.removeLayer(m));marks=[];if(line)map.removeLayer(line);line=null;document.getElementById('measureInfo').textContent='Pengukuran dihapus.';};

const searchInput=document.getElementById('tableSearch');
function applyTableFilters(){const term=(searchInput.value||'').toLowerCase();document.querySelectorAll('#facilityTable tbody tr').forEach(tr=>{const checked=[...document.querySelectorAll('.filter')].find(x=>x.value===tr.dataset.type);const typeVisible=!checked||checked.checked;tr.style.display=(typeVisible&&tr.innerText.toLowerCase().includes(term))?'':'none';});}
searchInput.addEventListener('input',applyTableFilters);
document.querySelectorAll('.filter').forEach(x=>x.addEventListener('change',applyTableFilters));
const modal=document.getElementById('editModal');
function openForm(record){document.getElementById('facilityForm').reset();document.getElementById('f_id').value=record?.id||'';document.getElementById('modalTitle').textContent=record?'Edit Fasilitas':'Tambah Fasilitas';['nama','jenis','kecamatan','alamat','latitude','longitude'].forEach(k=>document.getElementById('f_'+k).value=record?.[k]??'');modal.classList.add('open');}
document.getElementById('addData').addEventListener('click',()=>openForm(null));
document.querySelectorAll('.edit-btn').forEach(btn=>btn.addEventListener('click',()=>{try{openForm(JSON.parse(btn.dataset.record));}catch(e){alert('Data tidak dapat dibaca.');}}));
document.getElementById('closeModal').addEventListener('click',()=>modal.classList.remove('open'));
modal.addEventListener('click',e=>{if(e.target===modal)modal.classList.remove('open');});
</script>
</body>
</html>