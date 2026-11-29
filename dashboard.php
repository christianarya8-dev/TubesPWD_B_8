<?php
session_start();

if (!isset($_SESSION["id_pengguna"])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . "/config/database.php";

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

function aman($teks) {
    return htmlspecialchars((string)$teks, ENT_QUOTES, "UTF-8");
}

$idPengguna = (int)$_SESSION["id_pengguna"];
$nama = aman($_SESSION["nama_lengkap"] ?? "");
$csrfToken = aman($_SESSION["csrf_token"]);
$isAdmin = (($_SESSION["peran"] ?? "") === "admin");

// Hitung jumlah ruangan aktif
$totalRuanganTersedia = 0;
try {
    $stmtRuangan = $koneksi->query("SELECT COUNT(*) FROM ruangan WHERE status_ruangan = 'aktif'");
    $totalRuanganTersedia = (int)$stmtRuangan->fetchColumn();
} catch (PDOException $e) {
    error_log($e->getMessage());
}

// Hitung statistik peminjaman & ambil 5 pengajuan terbaru
$jumlahPending = 0;
$jumlahApproved = 0;
$daftarPengajuan = [];

try {
    if ($isAdmin) {
        $stmtStat = $koneksi->query(
            "SELECT
                SUM(CASE WHEN status_peminjaman = 'pending' THEN 1 ELSE 0 END) AS total_pending,
                SUM(CASE WHEN status_peminjaman = 'approved' THEN 1 ELSE 0 END) AS total_approved
             FROM peminjaman"
        );
        $stat = $stmtStat->fetch(PDO::FETCH_ASSOC);
        $jumlahPending = (int)($stat["total_pending"] ?? 0);
        $jumlahApproved = (int)($stat["total_approved"] ?? 0);

        $stmtList = $koneksi->query(
            "SELECT p.tanggal, p.jam_mulai, p.jam_selesai, p.keperluan, p.status_peminjaman,
                    r.kode_ruangan, r.nama_ruangan, u.nama_lengkap AS peminjam
             FROM peminjaman p
             JOIN ruangan r ON p.id_ruangan = r.id_ruangan
             JOIN pengguna u ON p.id_pengguna = u.id_pengguna
             ORDER BY p.tanggal_pengajuan DESC
             LIMIT 5"
        );
        $daftarPengajuan = $stmtList->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $stmtStat = $koneksi->prepare(
            "SELECT
                SUM(CASE WHEN status_peminjaman = 'pending' THEN 1 ELSE 0 END) AS total_pending,
                SUM(CASE WHEN status_peminjaman = 'approved' THEN 1 ELSE 0 END) AS total_approved
             FROM peminjaman
             WHERE id_pengguna = ?"
        );
        $stmtStat->execute([$idPengguna]);
        $stat = $stmtStat->fetch(PDO::FETCH_ASSOC);
        $jumlahPending = (int)($stat["total_pending"] ?? 0);
        $jumlahApproved = (int)($stat["total_approved"] ?? 0);

        $stmtList = $koneksi->prepare(
            "SELECT p.tanggal, p.jam_mulai, p.jam_selesai, p.keperluan, p.status_peminjaman,
                    r.kode_ruangan, r.nama_ruangan
             FROM peminjaman p
             JOIN ruangan r ON p.id_ruangan = r.id_ruangan
             WHERE p.id_pengguna = ?
             ORDER BY p.tanggal_pengajuan DESC
             LIMIT 5"
        );
        $stmtList->execute([$idPengguna]);
        $daftarPengajuan = $stmtList->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
}

// Susun baris tabel Pengajuan Terbaru
$barisTabelHtml = "";
if (empty($daftarPengajuan)) {
    $barisTabelHtml = '
    <tr>
      <td colspan="4" class="px-gutter-lg py-gutter-xl text-center">
        <div class="flex flex-col items-center justify-center gap-gutter-sm">
          <span class="material-symbols-outlined text-headline-lg text-outline" aria-hidden="true">inbox</span>
          <p class="font-body text-body-md text-on-surface-variant">Belum ada pengajuan peminjaman.</p>
        </div>
      </td>
    </tr>';
} else {
    $badgeMap = [
        "pending"   => ["label" => "Menunggu",  "kelas" => "bg-warning-container text-on-warning-container"],
        "approved"  => ["label" => "Disetujui", "kelas" => "bg-success-container text-on-success-container"],
        "rejected"  => ["label" => "Ditolak",   "kelas" => "bg-error-container text-on-error-container"],
        "cancelled" => ["label" => "Dibatalkan","kelas" => "bg-surface-container text-on-surface-variant"]
    ];

    foreach ($daftarPengajuan as $row) {
        $statusKey = $row["status_peminjaman"] ?? "pending";
        $badge = $badgeMap[$statusKey] ?? $badgeMap["pending"];
        $tanggalFmt = date("d M Y", strtotime($row["tanggal"]));
        $jamMulai = substr($row["jam_mulai"], 0, 5);
        $jamSelesai = substr($row["jam_selesai"], 0, 5);
        $infoPeminjam = $isAdmin && !empty($row["peminjam"])
            ? '<span class="block font-body text-label-md text-on-surface-variant">Oleh: ' . aman($row["peminjam"]) . '</span>'
            : "";

        $barisTabelHtml .= '
        <tr class="border-b border-outline-variant last:border-b-0 hover:bg-surface-container-low/60 transition-colors duration-state-change">
          <td class="px-gutter-md py-3.5">
            <span class="font-mono text-mono-md text-primary">' . aman($row["kode_ruangan"]) . '</span>
            <span class="block font-label text-label-lg text-on-surface">' . aman($row["nama_ruangan"]) . '</span>
            ' . $infoPeminjam . '
          </td>
          <td class="px-gutter-md py-3.5 font-body text-body-md text-on-surface whitespace-nowrap">
            <span>' . aman($tanggalFmt) . '</span>
            <span class="block font-mono text-mono-md text-on-surface-variant">' . aman($jamMulai . " - " . $jamSelesai) . '</span>
          </td>
          <td class="px-gutter-md py-3.5 font-body text-body-md text-on-surface">' . aman($row["keperluan"]) . '</td>
          <td class="px-gutter-md py-3.5">
            <span class="inline-flex items-center px-2.5 py-1 rounded-full font-label text-label-md ' . $badge["kelas"] . '">' . $badge["label"] . '</span>
          </td>
        </tr>';
    }
}

// Muat template HTML
$html = file_get_contents(__DIR__ . "/dashboard.xhtml");

if ($html === false) {
    http_response_code(500);
    exit("Template dashboard tidak ditemukan.");
}

// Tampilkan atau hapus blok menu sesuai peran pengguna
if ($isAdmin) {
    $html = preg_replace('/<!-- MAHASISWA_START -->.*?<!-- MAHASISWA_END -->/s', "", $html);
    $html = str_replace(["<!-- ADMIN_START -->", "<!-- ADMIN_END -->"], "", $html);
} else {
    $html = str_replace(["<!-- MAHASISWA_START -->", "<!-- MAHASISWA_END -->"], "", $html);
    $html = preg_replace('/<!-- ADMIN_START -->.*?<!-- ADMIN_END -->/s', "", $html);
}

// Isi placeholder dengan data pengguna
$html = strtr($html, [
    "{{JUDUL_DASHBOARD}}"   => $isAdmin ? "Dashboard Admin" : "Dashboard Mahasiswa",
    "{{NAMA_PENGGUNA}}"     => $nama,
    "{{RUANGAN_TERSEDIA}}"  => (string)$totalRuanganTersedia,
    "{{JUMLAH_PENDING}}"    => (string)$jumlahPending,
    "{{JUMLAH_APPROVED}}"   => (string)$jumlahApproved,
    "{{BARIS_PENGAJUAN}}"   => $barisTabelHtml,
    "{{CSRF_TOKEN}}"        => $csrfToken
]);

echo $html;