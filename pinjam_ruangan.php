<?php
session_start();
require_once __DIR__ . "/config/database.php";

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

function normalisasiJam($jam) {
    $jam = trim((string)$jam);
    if (preg_match('/^([01][0-9]|2[0-3]):([0-5][0-9])(?::[0-5][0-9])?$/', $jam, $m)) {
        return $m[1] . ":" . $m[2] . ":00";
    }
    return false;
}

$pesan = "";
$berhasil = false;

// Nilai awal form agar tidak hilang jika submit gagal
$idRuanganLama = "";
$tanggalLama = "";
$mulaiLama = "";
$selesaiLama = "";
$keperluanLama = "";
$pesertaLama = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";

    if (!is_string($token) || !hash_equals($_SESSION["csrf_token"], $token)) {
        http_response_code(403);
        exit("Permintaan tidak valid.");
    }

    $idRuangan = filter_input(INPUT_POST, "id_ruangan", FILTER_VALIDATE_INT);
    $tanggal = trim((string)($_POST["tanggal"] ?? ""));
    $mulaiRaw = trim((string)($_POST["jam_mulai"] ?? ""));
    $selesaiRaw = trim((string)($_POST["jam_selesai"] ?? ""));
    $keperluan = trim((string)($_POST["keperluan"] ?? ""));
    $peserta = filter_input(INPUT_POST, "jumlah_peserta", FILTER_VALIDATE_INT);

    // Simpan input sementara untuk ditampilkan ulang jika gagal
    $idRuanganLama = (string)($_POST["id_ruangan"] ?? "");
    $tanggalLama = $tanggal;
    $mulaiLama = substr($mulaiRaw, 0, 5);
    $selesaiLama = substr($selesaiRaw, 0, 5);
    $keperluanLama = $keperluan;
    $pesertaLama = (string)($_POST["jumlah_peserta"] ?? "");

    $awal = DateTimeImmutable::createFromFormat("!Y-m-d", $tanggal);
    $tanggalValid = $awal && $awal->format("Y-m-d") === $tanggal;

    $mulaiSql = normalisasiJam($mulaiRaw);
    $selesaiSql = normalisasiJam($selesaiRaw);

    if (!$idRuangan) {
        $pesan = "Silakan pilih ruangan terlebih dahulu.";
    } elseif (!$tanggalValid) {
        $pesan = "Format tanggal tidak valid.";
    } elseif ($tanggal < date("Y-m-d")) {
        $pesan = "Tanggal peminjaman tidak boleh di masa lalu.";
    } elseif ($mulaiSql === false || $selesaiSql === false) {
        $pesan = "Format jam mulai atau jam selesai tidak valid.";
    } elseif ($mulaiSql >= $selesaiSql) {
        $pesan = "Jam selesai harus lebih besar dari jam mulai.";
    } elseif ($keperluan === "") {
        $pesan = "Keperluan peminjaman wajib diisi.";
    } elseif (strlen($keperluan) > 255) {
        $pesan = "Keperluan maksimal 255 karakter.";
    } elseif (!$peserta || $peserta < 1) {
        $pesan = "Jumlah peserta minimal 1 orang.";
    } else {
        try {
            $koneksi->beginTransaction();

            // Kunci baris ruangan agar pengecekan jadwal berjalan berurutan (anti race-condition)
            $cekRuang = $koneksi->prepare(
                "SELECT kapasitas, status_ruangan
                 FROM ruangan
                 WHERE id_ruangan = ?
                 FOR UPDATE"
            );
            $cekRuang->execute([$idRuangan]);
            $ruang = $cekRuang->fetch(PDO::FETCH_ASSOC);

            if (!$ruang) {
                throw new RuntimeException("Ruangan tidak ditemukan.");
            }

            if ($ruang["status_ruangan"] !== "aktif") {
                throw new RuntimeException("Ruangan sedang tidak tersedia.");
            }

            if ($peserta > (int)$ruang["kapasitas"]) {
                throw new RuntimeException(
                    "Jumlah peserta (" . $peserta . " orang) melebihi kapasitas ruangan (" . (int)$ruang["kapasitas"] . " orang)."
                );
            }

            // Cek bentrok jadwal di ruangan dan tanggal yang sama (baik status pending maupun approved)
            $cekBentrok = $koneksi->prepare(
                "SELECT id_peminjaman, jam_mulai, jam_selesai, status_peminjaman
                 FROM peminjaman
                 WHERE id_ruangan = ?
                   AND tanggal = ?
                   AND status_peminjaman IN ('pending', 'approved')
                   AND jam_mulai < ?
                   AND jam_selesai > ?
                 LIMIT 1
                 FOR UPDATE"
            );
            $cekBentrok->execute([
                $idRuangan,
                $tanggal,
                $selesaiSql,
                $mulaiSql
            ]);
            $bentrok = $cekBentrok->fetch(PDO::FETCH_ASSOC);

            if ($bentrok) {
                $jamBentrokMulai = substr($bentrok["jam_mulai"], 0, 5);
                $jamBentrokSelesai = substr($bentrok["jam_selesai"], 0, 5);
                $statusBentrok = $bentrok["status_peminjaman"] === "approved" ? "sudah disetujui" : "sedang menunggu persetujuan";
                throw new RuntimeException(
                    "Jadwal bentrok! Ruangan tersebut sudah dipesan pada " . $tanggal . " pukul " . $jamBentrokMulai . "–" . $jamBentrokSelesai . " (" . $statusBentrok . ")."
                );
            }

            $simpan = $koneksi->prepare(
                "INSERT INTO peminjaman
                 (id_pengguna, id_ruangan, tanggal,
                  jam_mulai, jam_selesai, keperluan,
                  jumlah_peserta, status_peminjaman)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')"
            );
            $simpan->execute([
                (int)$_SESSION["id_pengguna"],
                $idRuangan,
                $tanggal,
                $mulaiSql,
                $selesaiSql,
                $keperluan,
                $peserta
            ]);

            $koneksi->commit();
            $berhasil = true;
            $pesan = "Pengajuan berhasil! Menunggu persetujuan admin.";

            // Kosongkan input setelah berhasil tersimpan
            $idRuanganLama = "";
            $tanggalLama = "";
            $mulaiLama = "";
            $selesaiLama = "";
            $keperluanLama = "";
            $pesertaLama = "";

        } catch (RuntimeException $e) {
            if ($koneksi->inTransaction()) {
                $koneksi->rollBack();
            }
            $pesan = $e->getMessage();

        } catch (Throwable $e) {
            if ($koneksi->inTransaction()) {
                $koneksi->rollBack();
            }
            error_log($e->getMessage());
            $pesan = "Gagal menyimpan peminjaman.";
        }
    }
}

// Ambil ruangan aktif untuk pilihan form
$sql = "SELECT r.id_ruangan, r.nama_ruangan,
               r.kapasitas, g.nama_gedung
        FROM ruangan r
        JOIN gedung g ON r.id_gedung = g.id_gedung
        WHERE r.status_ruangan = 'aktif'
        ORDER BY g.nama_gedung, r.nama_ruangan";

$daftarRuangan = $koneksi->query($sql)->fetchAll(PDO::FETCH_ASSOC);

// Susun opsi dropdown ruangan
$selectedDefault = ($idRuanganLama === "") ? ' selected="selected"' : "";
$opsiRuanganHtml = '<option value="" disabled="disabled"' . $selectedDefault . '>Pilih ruangan yang akan dipinjam...</option>' . "\n";

foreach ($daftarRuangan as $r) {
    $idItem = (int)$r["id_ruangan"];
    $namaRuanganItem = aman($r["nama_ruangan"]);
    $namaGedungItem = aman($r["nama_gedung"]);
    $kapasitasItem = (int)$r["kapasitas"];
    $selectedAttr = ((string)$idItem === $idRuanganLama) ? ' selected="selected"' : "";

    $opsiRuanganHtml .= '<option value="' . $idItem . '"' . $selectedAttr . '>'
        . $namaRuanganItem . " - " . $namaGedungItem . " (" . $kapasitasItem . " orang)"
        . "</option>\n";
}

// Muat template HTML
$html = file_get_contents(__DIR__ . "/pinjam_ruangan.xhtml");

if ($html === false) {
    http_response_code(500);
    exit("Template peminjaman ruangan tidak ditemukan.");
}

// Tampilkan atau hapus blok pesan notifikasi
if ($pesan !== "") {
    $html = str_replace(["<!-- PESAN_START -->", "<!-- PESAN_END -->"], "", $html);
} else {
    $html = preg_replace('/<!-- PESAN_START -->.*?<!-- PESAN_END -->/s', "", $html);
}

// Isi placeholder ke template HTML
$html = strtr($html, [
    "{{PESAN}}" => aman($pesan),
    "{{KELAS_PESAN}}" => $berhasil
        ? "bg-success-container text-on-success-container border border-success/30"
        : "bg-error-container text-on-error-container border border-error/30",
    "{{CSRF_TOKEN}}" => aman($_SESSION["csrf_token"]),
    "{{OPSI_RUANGAN}}" => $opsiRuanganHtml,
    "{{TANGGAL_MIN}}" => date("Y-m-d"),
    "{{TANGGAL_LAMA}}" => aman($tanggalLama),
    "{{MULAI_LAMA}}" => aman($mulaiLama),
    "{{SELESAI_LAMA}}" => aman($selesaiLama),
    "{{KEPERLUAN_LAMA}}" => aman($keperluanLama),
    "{{PESERTA_LAMA}}" => aman($pesertaLama)
]);

echo $html;