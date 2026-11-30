<?php
session_start();
require_once __DIR__ . "/config/database.php";

if (!isset($_SESSION["id_pengguna"])) {
    header("Location: login.php");
    exit;
}

if (($_SESSION["peran"] ?? "") !== "admin") {
    http_response_code(403);
    exit("Akses ditolak. Halaman khusus admin.");
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

function aman($nilai) {
    return htmlspecialchars(
        (string)$nilai,
        ENT_QUOTES,
        "UTF-8"
    );
}

$pesan = "";
$tipePesan = "sukses";

$daftarGedung = $koneksi->query(
    "SELECT id_gedung, nama_gedung
     FROM gedung
     ORDER BY nama_gedung ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$pilihanFasilitas = [
    "AC",
    "WiFi",
    "Proyektor",
    "Whiteboard",
    "Sound System"
];

$valGedung = (int)($daftarGedung[0]["id_gedung"] ?? 0);
$valKode = "";
$valNama = "";
$valKapasitas = "";
$valDeskripsi = "";
$valFasilitas = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";

    if (!is_string($token) || !hash_equals($_SESSION["csrf_token"], $token)) {
        http_response_code(403);
        exit("Permintaan tidak valid.");
    }

    $valGedung = (int)($_POST["id_gedung"] ?? 0);
    $valKode = strtoupper(trim($_POST["kode_ruangan"] ?? ""));
    $valNama = trim($_POST["nama_ruangan"] ?? "");
    $valKapasitas = trim($_POST["kapasitas"] ?? "");
    $valDeskripsi = trim($_POST["deskripsi"] ?? "");
    $rawFasilitas = $_POST["fasilitas"] ?? [];

    if (is_array($rawFasilitas)) {
        $valFasilitas = array_values(array_intersect($pilihanFasilitas, $rawFasilitas));
    }

    $kapasitasInt = filter_var($valKapasitas, FILTER_VALIDATE_INT);

    $gedungValid = false;
    foreach ($daftarGedung as $g) {
        if ((int)$g["id_gedung"] === $valGedung) {
            $gedungValid = true;
            break;
        }
    }

    if (!$gedungValid) {
        $pesan = "Gedung yang dipilih tidak valid.";
        $tipePesan = "error";
    } elseif ($valKode === "" || strlen($valKode) > 30) {
        $pesan = "Kode ruangan wajib diisi (maksimal 30 karakter).";
        $tipePesan = "error";
    } elseif ($valNama === "" || strlen($valNama) > 100) {
        $pesan = "Nama ruangan wajib diisi (maksimal 100 karakter).";
        $tipePesan = "error";
    } elseif ($kapasitasInt === false || $kapasitasInt < 1) {
        $pesan = "Kapasitas ruangan minimal 1 orang.";
        $tipePesan = "error";
    } elseif (strlen($valDeskripsi) > 1000) {
        $pesan = "Deskripsi maksimal 1000 karakter.";
        $tipePesan = "error";
    } else {
        try {
            $cekKode = $koneksi->prepare(
                "SELECT COUNT(*)
                 FROM ruangan
                 WHERE UPPER(kode_ruangan) = ?"
            );
            $cekKode->execute([$valKode]);

            if ((int)$cekKode->fetchColumn() > 0) {
                throw new RuntimeException("Kode ruangan sudah terdaftar.");
            }

            $koneksi->beginTransaction();

            $insertRuangan = $koneksi->prepare(
                "INSERT INTO ruangan (
                    id_gedung,
                    kode_ruangan,
                    nama_ruangan,
                    kapasitas,
                    deskripsi,
                    status_ruangan
                 ) VALUES (?, ?, ?, ?, ?, 'aktif')"
            );
            $insertRuangan->execute([
                $valGedung,
                $valKode,
                $valNama,
                $kapasitasInt,
                $valDeskripsi
            ]);

            $idRuanganBaru = (int)$koneksi->lastInsertId();

            // Simpan fasilitas jika tabel fasilitas tersedia
            // Simpan fasilitas jika tabel fasilitas tersedia
            if (!empty($valFasilitas)) {
                $stmtCekFas = $koneksi->prepare(
                    "SELECT id_fasilitas
                     FROM fasilitas
                     WHERE nama_fasilitas = ?
                     LIMIT 1"
                );
                $stmtInsRel = $koneksi->prepare(
                    "INSERT IGNORE INTO fasilitas_ruangan (id_ruangan, id_fasilitas)
                     VALUES (?, ?)"
                );

                foreach ($valFasilitas as $namaFas) {
                    $stmtCekFas->execute([$namaFas]);
                    $idFas = $stmtCekFas->fetchColumn();
                    if ($idFas) {
                        $stmtInsRel->execute([$idRuanganBaru, (int)$idFas]);
                    }
                }
            }

            $koneksi->commit();

            header("Location: daftar_ruangan.php?berhasil=tambah");
            exit;
        } catch (RuntimeException $e) {
            if ($koneksi->inTransaction()) {
                $koneksi->rollBack();
            }
            $pesan = $e->getMessage();
            $tipePesan = "error";
        } catch (Throwable $e) {
            if ($koneksi->inTransaction()) {
                $koneksi->rollBack();
            }
            error_log($e->getMessage());
            $pesan = "Gagal menyimpan ruangan baru.";
            $tipePesan = "error";
        }
    }
}

$opsiGedungHtml = "";
if (empty($daftarGedung)) {
    $opsiGedungHtml = '<option value="">Belum ada data gedung</option>';
} else {
    foreach ($daftarGedung as $g) {
        $idG = (int)$g["id_gedung"];
        $namaG = aman($g["nama_gedung"]);
        $selected = ($idG === $valGedung) ? ' selected="selected"' : "";
        $opsiGedungHtml .= '<option value="' . $idG . '" data-nama-gedung="' . $namaG . '"' . $selected . '>' . $namaG . '</option>';
    }
}

$fasilitasHtml = "";
foreach ($pilihanFasilitas as $fas) {
    $fasAman = aman($fas);
    $checked = in_array($fas, $valFasilitas, true) ? ' checked="checked"' : "";
    $fasilitasHtml .= '
        <label class="cursor-pointer">
            <input type="checkbox" name="fasilitas[]" value="' . $fasAman . '" class="fac-check sr-only peer"' . $checked . '>
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full border border-outline-variant bg-surface-container-low text-on-surface-variant font-label text-label-md peer-checked:bg-primary-container peer-checked:text-on-primary-container peer-checked:border-primary transition-colors duration-state-change">' . $fasAman . '</span>
        </label>';
}

$html = file_get_contents(__DIR__ . "/tambah_ruangan.xhtml");

if ($html === false) {
    http_response_code(500);
    exit("Template tambah ruangan tidak ditemukan.");
}

if ($pesan !== "") {
    $html = str_replace(["<!-- PESAN_START -->", "<!-- PESAN_END -->"], "", $html);
} else {
    $html = preg_replace('/<!-- PESAN_START -->.*?<!-- PESAN_END -->/s', "", $html);
}

$html = strtr($html, [
    "{{CSRF_TOKEN}}"      => aman($_SESSION["csrf_token"]),
    "{{PESAN}}"           => aman($pesan),
    "{{KELAS_PESAN}}"     => $tipePesan === "error"
        ? "bg-error-container text-on-error-container border border-error/30"
        : "bg-success-container text-on-success-container border border-success/30",
    "{{OPSI_GEDUNG}}"     => $opsiGedungHtml,
    "{{VAL_KODE}}"        => aman($valKode),
    "{{VAL_KAPASITAS}}"   => aman($valKapasitas),
    "{{VAL_NAMA}}"        => aman($valNama),
    "{{VAL_DESKRIPSI}}"   => aman($valDeskripsi),
    "{{DAFTAR_FASILITAS}}"=> $fasilitasHtml
]);

echo $html;