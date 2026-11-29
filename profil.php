<?php
session_start();
require_once __DIR__ . "/config/database.php";

// Wajib login
if (!isset($_SESSION["id_pengguna"])) {
    header("Location: login.php");
    exit;
}

function aman($teks) {
    return htmlspecialchars((string)$teks, ENT_QUOTES, "UTF-8");
}

function buatAvatarDefault($nama) {$kata = preg_split('/\s+/', trim((string)$nama));$inisial = "";
    foreach ($kata as$bagian) {
        if ($bagian !== "") {
            $inisial .= strtoupper(substr($bagian, 0, 1));
            if (strlen($inisial) >= 2) {
                break;
            }
        }
    }
    if ($inisial === "") {
        $inisial = "CS";
    }

    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="160" height="160" viewBox="0 0 160 160">'
        . '<rect width="160" height="160" rx="80" fill="#00236F"/>'
        . '<text x="80" y="92" font-family="Arial, sans-serif" font-size="52" font-weight="bold" '
        . 'fill="#ffffff" text-anchor="middle">' . htmlspecialchars($inisial, ENT_XML1, "UTF-8") . '</text>'
        . '</svg>';

    return "data:image/svg+xml;charset=UTF-8," . rawurlencode($svg);
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$id = (int)$_SESSION["id_pengguna"];
$pesan = "";
$berhasil = false;

// Ambil data pengguna dari MySQL
$stmt =$koneksi->prepare(
    "SELECT id_pengguna, nama_lengkap, email, kata_sandi,
            peran, nomor_identitas, no_telepon, foto_profil
     FROM pengguna
     WHERE id_pengguna = ?"
);
$stmt->execute([$id]);
$pengguna =$stmt->fetch(PDO::FETCH_ASSOC);

if (!$pengguna) {
    session_destroy();
    header("Location: login.php");
    exit;
}

// Proses ketika form dikirim
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token =$_POST["csrf_token"] ?? "";

    if (!is_string($token) || !hash_equals($_SESSION["csrf_token"], $token)) {
        http_response_code(403);
        exit("Token tidak valid.");
    }

    $aksi =$_POST["aksi"] ?? "update_profil";

    if ($aksi === "hapus_foto_profil") {
        if (!empty($pengguna["foto_profil"])) {
            $pathLama = __DIR__ . "/" . ltrim((string)$pengguna["foto_profil"], "/");
            if (is_file($pathLama)) {
                @unlink($pathLama);
            }

            $hapusFotoStmt =$koneksi->prepare(
                "UPDATE pengguna SET foto_profil = NULL WHERE id_pengguna = ?"
            );
            $hapusFotoStmt->execute([$id]);

            $berhasil = true;
            $pesan = "Foto profil berhasil dihapus.";

            $stmt->execute([$id]);
            $pengguna =$stmt->fetch(PDO::FETCH_ASSOC);
        } else {
            $pesan = "Tidak ada foto profil yang tersimpan.";
        }
    } elseif ($aksi === "ubah_sandi") {
        $sandiSaatIni =$_POST["sandi_saat_ini"] ?? "";
        $sandiBaru =$_POST["sandi_baru"] ?? "";
        $konfirmasiSandi =$_POST["konfirmasi_sandi"] ?? "";

      if ($sandiSaatIni === "" || $sandiBaru === "" || $konfirmasiSandi === "") {
            $pesan = "Semua kolom kata sandi wajib diisi.";
        } elseif (!password_verify($sandiSaatIni, (string)$pengguna["kata_sandi"])) {
            $pesan = "Kata sandi saat ini tidak sesuai.";
        } elseif (strlen($sandiBaru) < 8) {
            $pesan = "Kata sandi baru minimal 8 karakter.";
        } elseif ($sandiBaru !== $konfirmasiSandi) {
            $pesan = "Konfirmasi kata sandi baru tidak cocok.";
        } else {
            $hashBaru = password_hash($sandiBaru, PASSWORD_DEFAULT);
            $updSandi =$koneksi->prepare(
                "UPDATE pengguna SET kata_sandi = ? WHERE id_pengguna = ?"
            );
            $updSandi->execute([$hashBaru,$id]);

            $berhasil = true;
            $pesan = "Kata sandi berhasil diperbarui.";
            $stmt->execute([$id]);
            $pengguna =$stmt->fetch(PDO::FETCH_ASSOC);
        }
    } else {
        $nama = trim($_POST["nama_lengkap"] ?? "");
        $identitas = trim($_POST["nomor_identitas"] ?? "");
        $telepon = trim($_POST["no_telepon"] ?? "");
        $fotoBaruDb =$pengguna["foto_profil"] ?? null;
        $errorUpload = "";

        // Proses upload foto profil baru jika dipilih
        if (isset($_FILES["foto_profil"]) && $_FILES["foto_profil"]["error"] !== UPLOAD_ERR_NO_FILE) {
            $fileFoto =$_FILES["foto_profil"];

            if ($fileFoto["error"] !== UPLOAD_ERR_OK) {
                $errorUpload = "Gagal mengunggah foto profil. Silakan coba lagi.";
            } elseif ($fileFoto["size"] > 2 * 1024 * 1024) {
                $errorUpload = "Ukuran foto profil maksimal 2 MB.";
            } else {
                $finfo = finfo_open(FILEINFO_MIME_TYPE);$mime = finfo_file($finfo,$fileFoto["tmp_name"]);
                finfo_close($finfo);

                $ekstensiDiizinkan = [
                    "image/jpeg" => "jpg",
                    "image/png" => "png",
                    "image/webp" => "webp"
                ];

                if ($errorUpload !== "") {
                    $pesan = $errorUpload;
                } elseif ($nama === "") {
                    $pesan = "Nama lengkap wajib diisi.";
                } elseif (strlen($nama) > 100) {
                    $pesan = "Nama lengkap maksimal 100 karakter.";
                } elseif ($identitas !== "" && !preg_match('/^[0-9]+$/', $identitas)) {
                    $pesan = "Nomor identitas / NIM hanya boleh berisi angka.";
                } elseif (strlen($identitas) > 30) {
                    $pesan = "Nomor identitas maksimal 30 karakter.";
                } elseif ($telepon !== "" && !preg_match('/^[0-9+\-\s]+$/', $telepon)) {
                    $pesan = "Nomor telepon hanya boleh berisi karakter angka yang valid.";
                } elseif (strlen($telepon) > 20) {
                    $pesan = "Nomor telepon maksimal 20 karakter.";
                }
            }
        }

        if ($errorUpload !== "") {
            $pesan =$errorUpload;
        } elseif ($nama === "") {
            $pesan = "Nama lengkap wajib diisi.";
        } elseif (strlen($nama) > 100) {$pesan = "Nama lengkap maksimal 100 karakter.";
        } elseif ($identitas !== "" && !preg_match('/^[0-9]+$/', $identitas)) {$pesan = "Nomor identitas / NIM hanya boleh berisi angka.";
        } elseif (strlen($identitas) > 30) {$pesan = "Nomor identitas maksimal 30 karakter.";
        } elseif ($telepon !== "" && !preg_match('/^[0-9+\-\s]+$/', $telepon)) {$pesan = "Nomor telepon hanya boleh berisi karakter angka yang valid.";
        } elseif (strlen($telepon) > 20) {$pesan = "Nomor telepon maksimal 20 karakter.";
        } else {
            $update =$koneksi->prepare(
                "UPDATE pengguna
                 SET nama_lengkap = ?,
                     nomor_identitas = ?,
                     no_telepon = ?,
                     foto_profil = ?
                 WHERE id_pengguna = ?"
            );

            $update->execute([$nama,
                $identitas !== "" ? $identitas : null,
                $telepon !== "" ? $telepon : null,
                $fotoBaruDb,$id
            ]);

            $_SESSION["nama_lengkap"] = $nama;
            $berhasil = true;
            $pesan = "Profil dan foto berhasil diperbarui!";

            $stmt->execute([$id]);
            $pengguna =$stmt->fetch(PDO::FETCH_ASSOC);
        }
    }
}

// Tentukan URL foto profil yang akan ditampilkan
$adaFotoTersimpan = false;
$fotoUrl = buatAvatarDefault($pengguna["nama_lengkap"]);

if (!empty($pengguna["foto_profil"])) {
    $relPath = ltrim((string)$pengguna["foto_profil"], "/");
    $fullPath = __DIR__ . "/" . $relPath;
    if (is_file($fullPath)) {
        $fotoUrl =$relPath . "?v=" . filemtime($fullPath);$adaFotoTersimpan = true;
    }
}

$peranRaw = strtolower((string)($pengguna["peran"] ?? "mahasiswa"));
$labelPeran = $peranRaw === "admin" ? "Administrator" : ucfirst($peranRaw);
$deskripsiPeran =$peranRaw === "admin"
    ? "Pengelola Ruangan & Peminjaman Kampus"
    : "Peminjam Ruangan Kampus";

// Muat template HTML
$html = file_get_contents(__DIR__ . "/profil.xhtml");

if ($html === false) {
    http_response_code(500);
    exit("Template profil tidak ditemukan.");
}

// Tampilkan atau hapus blok pesan notifikasi
if ($pesan !== "") {
    $html = str_replace(["<!-- PESAN_START -->", "<!-- PESAN_END -->"], "", $html);
} else {
    $html = preg_replace('/<!-- PESAN_START -->.*?<!-- PESAN_END -->/s', "", $html);
}

// Tampilkan atau sembunyikan tombol hapus foto cepat jika sudah ada foto tersimpan
if ($adaFotoTersimpan) {
    $html = str_replace(["<!-- HAPUS_FOTO_START -->", "<!-- HAPUS_FOTO_END -->"], "", $html);
} else {
    $html = preg_replace('/<!-- HAPUS_FOTO_START -->.*?<!-- HAPUS_FOTO_END -->/s', "", $html);
}

// Isi placeholder dengan data pengguna yang sudah diamankan
$html = strtr($html, [
    "{{PESAN}}"            => aman($pesan),
    "{{KELAS_PESAN}}"      => $berhasil
        ? "bg-success-container text-on-success-container border border-success/30"
        : "bg-error-container text-on-error-container border border-error/30",
    "{{FOTO_PROFIL}}"      => aman($fotoUrl),
    "{{EMAIL}}"            => aman($pengguna["email"]),
    "{{PERAN}}"            => aman($labelPeran),
    "{{DESKRIPSI_PERAN}}"  => aman($deskripsiPeran),
    "{{CSRF_TOKEN}}"       => aman($_SESSION["csrf_token"]),
    "{{NAMA_LENGKAP}}"     => aman($pengguna["nama_lengkap"]),
    "{{NOMOR_IDENTITAS}}"  => aman($pengguna["nomor_identitas"] ?? ""),
    "{{NO_TELEPON}}"       => aman($pengguna["no_telepon"] ?? "")
]);

echo $html;