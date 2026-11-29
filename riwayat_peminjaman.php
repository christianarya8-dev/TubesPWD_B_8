<?php
session_start();

require_once __DIR__ . "/config/database.php";

// Pengguna harus login
if (!isset($_SESSION["id_pengguna"])) {
    header("Location: login.php");
    exit;
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

function aman($nilai) {
    return htmlspecialchars((string)$nilai, ENT_QUOTES, "UTF-8");
}

// Ambil hanya peminjaman milik pengguna yang login
$sql = "SELECT
            p.id_peminjaman,
            r.kode_ruangan,
            r.nama_ruangan,
            g.nama_gedung,
            p.tanggal,
            p.jam_mulai,
            p.jam_selesai,
            p.keperluan,
            p.jumlah_peserta,
            p.status_peminjaman,
            p.catatan_admin
        FROM peminjaman p
        INNER JOIN ruangan r
            ON p.id_ruangan = r.id_ruangan
        INNER JOIN gedung g
            ON r.id_gedung = g.id_gedung
        WHERE p.id_pengguna = :id_pengguna
        ORDER BY p.tanggal DESC, p.jam_mulai DESC";

$stmt = $koneksi->prepare($sql);
$stmt->execute([
    ":id_pengguna" => (int)$_SESSION["id_pengguna"]
]);

$riwayat = $stmt->fetchAll(PDO::FETCH_ASSOC);
$csrfToken = aman($_SESSION["csrf_token"]);

// Hitung jumlah per status untuk tab filter
$jumlahSemua = count($riwayat);
$jumlahPending = 0;
$jumlahApproved = 0;
$jumlahRejected = 0;
$jumlahCancelled = 0;

foreach ($riwayat as $item) {
    $st = $item["status_peminjaman"] ?? "";
    if ($st === "pending") {
        $jumlahPending++;
    } elseif ($st === "approved") {
        $jumlahApproved++;
    } elseif ($st === "rejected") {
        $jumlahRejected++;
    } elseif ($st === "cancelled") {
        $jumlahCancelled++;
    }
}

$badgeMap = [
    "pending"   => ["label" => "Pending",    "kelas" => "bg-warning-container text-on-warning-container"],
    "approved"  => ["label" => "Approved",   "kelas" => "bg-success-container text-on-success-container"],
    "rejected"  => ["label" => "Rejected",   "kelas" => "bg-error-container text-on-error-container"],
    "cancelled" => ["label" => "Dibatalkan", "kelas" => "bg-surface-container text-on-surface-variant"]
];

// Susun baris tabel riwayat peminjaman
$barisTabelHtml = "";

if (empty($riwayat)) {
    $barisTabelHtml = '
    <tr>
      <td colspan="5" class="px-gutter-lg py-gutter-xl text-center">
        <div class="flex flex-col items-center justify-center gap-gutter-sm">
          <span class="material-symbols-outlined text-headline-lg text-outline" aria-hidden="true">history</span>
          <p class="font-body text-body-md text-on-surface-variant">Belum ada riwayat pengajuan peminjaman.</p>
        </div>
      </td>
    </tr>';
} else {
    foreach ($riwayat as $p) {
        $idPeminjaman = (int)$p["id_peminjaman"];
        $kodeRuangan = aman($p["kode_ruangan"]);
        $namaRuangan = aman($p["nama_ruangan"]);
        $namaGedung = aman($p["nama_gedung"]);
        $tanggal = aman($p["tanggal"]);
        $jamMulai = aman(substr($p["jam_mulai"], 0, 5));
        $jamSelesai = aman(substr($p["jam_selesai"], 0, 5));
        $keperluan = aman($p["keperluan"]);
        $jumlahPeserta = (int)$p["jumlah_peserta"];
        $statusRaw = $p["status_peminjaman"] ?? "pending";
        $badge = $badgeMap[$statusRaw] ?? [
            "label" => ucfirst($statusRaw),
            "kelas" => "bg-surface-container text-on-surface-variant"
        ];
        $catatanAdmin = trim((string)($p["catatan_admin"] ?? ""));

        $catatanHtml = $catatanAdmin !== ""
            ? '<span class="block mt-1 font-body text-label-md text-on-surface-variant">Catatan: ' . aman($catatanAdmin) . '</span>'
            : "";

        if ($statusRaw === "pending") {
            $kolomAksi = '
                <div class="inline-flex items-center justify-end gap-2">
                    <a href="edit_peminjaman.php?id=' . $idPeminjaman . '" class="inline-flex items-center gap-1 px-3 py-1.5 rounded border border-outline-variant bg-surface-container-lowest text-on-surface font-label text-label-md hover:border-primary hover:text-primary transition-colors duration-state-change">
                        <span class="material-symbols-outlined text-label-lg" aria-hidden="true">edit</span>
                        <span>Edit</span>
                    </a>
                    <form method="post"
                          action="batalkan_peminjaman.php"
                          class="form-batal inline m-0"
                          onsubmit="return confirm(\'Yakin ingin membatalkan peminjaman ini?\');">
                        <input type="hidden" name="csrf_token" value="' . $csrfToken . '" />
                        <input type="hidden" name="id_peminjaman" value="' . $idPeminjaman . '" />
                        <button type="submit" class="inline-flex items-center gap-1 px-3 py-1.5 rounded border border-error/30 bg-error-container/50 text-on-error-container font-label text-label-md hover:bg-error hover:text-on-error transition-colors duration-state-change">
                            <span class="material-symbols-outlined text-label-lg" aria-hidden="true">cancel</span>
                            <span>Batalkan</span>
                        </button>
                    </form>
                </div>';
        } else {
            $kolomAksi = '<span class="font-body text-body-md text-on-surface-variant">-</span>';
        }

        $barisTabelHtml .= '
            <tr class="history-row border-b border-outline-variant last:border-b-0 hover:bg-surface-container-low/60 transition-colors duration-state-change"
                data-status="' . aman($statusRaw) . '">
                <td class="px-gutter-md py-3.5">
                    <span class="font-mono text-mono-md text-primary">' . $kodeRuangan . '</span>
                    <span class="block font-label text-label-lg text-on-surface">' . $namaRuangan . '</span>
                    <span class="block font-body text-label-md text-on-surface-variant">' . $namaGedung . '</span>
                </td>
                <td class="px-gutter-md py-3.5 font-body text-body-md text-on-surface whitespace-nowrap">
                    <span>' . $tanggal . '</span>
                    <span class="block font-mono text-mono-md text-on-surface-variant">' . $jamMulai . ' - ' . $jamSelesai . '</span>
                </td>
                <td class="px-gutter-md py-3.5 font-body text-body-md text-on-surface">
                    <span>' . $keperluan . '</span>
                    <span class="block font-body text-label-md text-on-surface-variant tabular-nums">' . $jumlahPeserta . ' orang</span>
                </td>
                <td class="px-gutter-md py-3.5">
                    <span class="inline-flex items-center px-2.5 py-1 rounded-full font-label text-label-md ' . $badge["kelas"] . '">' . aman($badge["label"]) . '</span>
                    ' . $catatanHtml . '
                </td>
                <td class="px-gutter-md py-3.5 text-right whitespace-nowrap">' . $kolomAksi . '</td>
            </tr>';
    }

    $barisTabelHtml .= '
    <tr id="no-filter-row" class="hidden">
      <td colspan="5" class="px-gutter-lg py-gutter-xl text-center">
        <div class="flex flex-col items-center justify-center gap-gutter-sm">
          <span class="material-symbols-outlined text-headline-lg text-outline" aria-hidden="true">filter_list_off</span>
          <p class="font-body text-body-md text-on-surface-variant">Tidak ada riwayat peminjaman untuk filter status ini.</p>
        </div>
      </td>
    </tr>';
}

// Muat template HTML
$html = file_get_contents(__DIR__ . "/riwayat_peminjaman.xhtml");

if ($html === false) {
    http_response_code(500);
    exit("Template riwayat peminjaman tidak ditemukan.");
}

// Isi placeholder ke template HTML
$html = strtr($html, [
    "{{JUMLAH_SEMUA}}"     => (string)$jumlahSemua,
    "{{JUMLAH_PENDING}}"   => (string)$jumlahPending,
    "{{JUMLAH_APPROVED}}"  => (string)$jumlahApproved,
    "{{JUMLAH_REJECTED}}"  => (string)$jumlahRejected,
    "{{JUMLAH_CANCELLED}}" => (string)$jumlahCancelled,
    "{{DAFTAR_BARIS}}"     => $barisTabelHtml
]);

echo $html;