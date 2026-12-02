<?php
session_start();

if (!isset($_SESSION["id_pengguna"])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . "/config/database.php";

function aman($teks) {
    return htmlspecialchars((string)$teks, ENT_QUOTES, "UTF-8");
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$idPengguna = (int)$_SESSION["id_pengguna"];
$pesan      = $_SESSION["flash_pesan"] ?? "";
$kelasPesan = $_SESSION["flash_kelas"] ?? "";
unset($_SESSION["flash_pesan"], $_SESSION["flash_kelas"]);

// Ambil struktur kolom tabel `pengguna` agar aman untuk semua kolom profil
try {
    $colsStmt = $koneksi->query("SHOW COLUMNS FROM pengguna");
    $kolomTabel = $colsStmt->fetchAll(PDO::FETCH_COLUMN);

    // Pastikan kolom foto_profil tersedia di tabel pengguna
    if (!in_array("foto_profil", $kolomTabel, true) && !in_array("foto", $kolomTabel, true)) {
        try {
            $koneksi->exec("ALTER TABLE pengguna ADD COLUMN foto_profil VARCHAR(255) NULL");
            $kolomTabel[] = "foto_profil";
        } catch (PDOException $e) {
            error_log($e->getMessage());
        }
    }

    $stmt = $koneksi->prepare("SELECT * FROM pengguna WHERE id_pengguna = ? LIMIT 1");
    $stmt->execute([$idPengguna]);
    $pengguna = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$pengguna) {
        header("Location: login.php");
        exit;
    }
} catch (PDOException $e) {
    die("Kesalahan database: " . $e->getMessage());
}

// Deteksi nama kolom opsional pada tabel `pengguna`
$kolomNim   = in_array("nomor_identitas", $kolomTabel, true) ? "nomor_identitas" : (in_array("nim", $kolomTabel, true) ? "nim" : null);
$kolomTelp  = in_array("no_telepon", $kolomTabel, true) ? "no_telepon" : (in_array("no_hp", $kolomTabel, true) ? "no_hp" : (in_array("telepon", $kolomTabel, true) ? "telepon" : null));
$kolomProdi = in_array("program_studi", $kolomTabel, true) ? "program_studi" : (in_array("prodi", $kolomTabel, true) ? "prodi" : null);
$kolomFoto  = in_array("foto_profil", $kolomTabel, true) ? "foto_profil" : (in_array("foto", $kolomTabel, true) ? "foto" : null);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";
    $aksi  = $_POST["aksi"] ?? "";

    if (!is_string($token) || !hash_equals($_SESSION["csrf_token"], $token)) {
        http_response_code(403);
        exit("Permintaan tidak valid.");
    }

    // 1. Update Profil & Unggah Foto Profil
    if ($aksi === "update_profil") {
        $namaLengkap    = trim($_POST["nama_lengkap"] ?? "");
        $nomorIdentitas = trim($_POST["nomor_identitas"] ?? "");
        $noTelepon      = trim($_POST["no_telepon"] ?? "");
        $programStudi   = trim($_POST["program_studi"] ?? "");

        if ($namaLengkap === "") {
            $_SESSION["flash_pesan"] = "Nama lengkap wajib diisi.";
            $_SESSION["flash_kelas"] = "bg-error-container";
            header("Location: profil.php");
            exit;
        }

        $namaFileBaru = ($kolomFoto !== null) ? ($pengguna[$kolomFoto] ?? null) : null;

        // Proses upload foto jika pengguna memilih file baru
        if ($kolomFoto !== null && isset($_FILES["foto_profil"]) && $_FILES["foto_profil"]["error"] !== UPLOAD_ERR_NO_FILE) {
            if ($_FILES["foto_profil"]["error"] === UPLOAD_ERR_OK) {
                $fileTmp  = $_FILES["foto_profil"]["tmp_name"];
                $fileName = $_FILES["foto_profil"]["name"];
                $fileSize = $_FILES["foto_profil"]["size"];
                $ext      = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
                $allowed  = ["jpg", "jpeg", "png", "webp"];

                if (!in_array($ext, $allowed, true)) {
                    $_SESSION["flash_pesan"] = "Format foto harus JPG, JPEG, PNG, atau WEBP.";
                    $_SESSION["flash_kelas"] = "bg-error-container";
                    header("Location: profil.php");
                    exit;
                }

                if ($fileSize > 2 * 1024 * 1024) {
                    $_SESSION["flash_pesan"] = "Ukuran maksimal foto profil adalah 2MB.";
                    $_SESSION["flash_kelas"] = "bg-error-container";
                    header("Location: profil.php");
                    exit;
                }

                $uploadDir = __DIR__ . "/uploads/profil/";
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }

                $fileBaru = "profil_" . $idPengguna . "_" . time() . "." . $ext;
                $tujuan   = $uploadDir . $fileBaru;

                if (move_uploaded_file($fileTmp, $tujuan)) {
                    // Hapus foto lama jika ada
                    if (!empty($namaFileBaru)) {
                        $fileLama = basename($namaFileBaru);
                        if (is_file($uploadDir . $fileLama)) {
                            @unlink($uploadDir . $fileLama);
                        }
                    }
                    $namaFileBaru = $fileBaru;
                } else {
                    $_SESSION["flash_pesan"] = "Gagal menyimpan foto ke folder uploads/profil/.";
                    $_SESSION["flash_kelas"] = "bg-error-container";
                    header("Location: profil.php");
                    exit;
                }
            } else {
                $_SESSION["flash_pesan"] = "Terjadi kesalahan saat mengunggah foto.";
                $_SESSION["flash_kelas"] = "bg-error-container";
                header("Location: profil.php");
                exit;
            }
        }

        // Susun query UPDATE sesuai kolom yang ada di tabel `pengguna`
        $setFields = ["nama_lengkap = ?"];
        $params    = [$namaLengkap];

        if ($kolomNim !== null) {
            $setFields[] = "{$kolomNim} = ?";
            $params[]    = $nomorIdentitas;
        }
        if ($kolomTelp !== null) {
            $setFields[] = "{$kolomTelp} = ?";
            $params[]    = $noTelepon;
        }
        if ($kolomProdi !== null) {
            $setFields[] = "{$kolomProdi} = ?";
            $params[]    = $programStudi;
        }
        if ($kolomFoto !== null) {
            $setFields[] = "{$kolomFoto} = ?";
            $params[]    = $namaFileBaru;
        }

        $params[] = $idPengguna;

        try {
            $sql = "UPDATE pengguna SET " . implode(", ", $setFields) . " WHERE id_pengguna = ?";
            $stmtUpd = $koneksi->prepare($sql);
            $stmtUpd->execute($params);

            $_SESSION["nama_lengkap"] = $namaLengkap;
            $_SESSION["flash_pesan"]  = "Perubahan profil berhasil disimpan.";
            $_SESSION["flash_kelas"]  = "bg-success-container";
        } catch (PDOException $e) {
            $_SESSION["flash_pesan"] = "Gagal memperbarui profil: " . $e->getMessage();
            $_SESSION["flash_kelas"] = "bg-error-container";
        }

        header("Location: profil.php");
        exit;
    }

    // 2. Ubah Kata Sandi
    elseif ($aksi === "ubah_sandi") {
        $sandiSaatIni    = $_POST["sandi_saat_ini"] ?? "";
        $sandiBaru       = $_POST["sandi_baru"] ?? "";
        $konfirmasiSandi = $_POST["konfirmasi_sandi"] ?? "";

        if ($sandiSaatIni === "" || $sandiBaru === "" || $konfirmasiSandi === "") {
            $_SESSION["flash_pesan"] = "Semua kolom kata sandi wajib diisi.";
            $_SESSION["flash_kelas"] = "bg-error-container";
        } elseif (!password_verify($sandiSaatIni, $pengguna["kata_sandi"])) {
            $_SESSION["flash_pesan"] = "Kata sandi saat ini tidak sesuai.";
            $_SESSION["flash_kelas"] = "bg-error-container";
        } elseif (strlen($sandiBaru) < 8) {
            $_SESSION["flash_pesan"] = "Kata sandi baru minimal harus 8 karakter.";
            $_SESSION["flash_kelas"] = "bg-error-container";
        } elseif ($sandiBaru !== $konfirmasiSandi) {
            $_SESSION["flash_pesan"] = "Konfirmasi kata sandi baru tidak cocok.";
            $_SESSION["flash_kelas"] = "bg-error-container";
        } else {
            $hashBaru = password_hash($sandiBaru, PASSWORD_DEFAULT);
            $updPass  = $koneksi->prepare("UPDATE pengguna SET kata_sandi = ? WHERE id_pengguna = ?");
            $updPass->execute([$hashBaru, $idPengguna]);

            $_SESSION["flash_pesan"] = "Kata sandi berhasil diperbarui.";
            $_SESSION["flash_kelas"] = "bg-success-container";
        }

        header("Location: profil.php");
        exit;
    }

    // 3. Hapus Foto Profil
    elseif ($aksi === "hapus_foto_profil") {
        $uploadDir = __DIR__ . "/uploads/profil/";
        $fotoLama  = ($kolomFoto !== null) ? ($pengguna[$kolomFoto] ?? "") : "";

        if ($kolomFoto !== null && !empty($fotoLama)) {
            $fileLama = basename($fotoLama);
            if (is_file($uploadDir . $fileLama)) {
                @unlink($uploadDir . $fileLama);
            }

            $hapus = $koneksi->prepare("UPDATE pengguna SET {$kolomFoto} = NULL WHERE id_pengguna = ?");
            $hapus->execute([$idPengguna]);

            $_SESSION["flash_pesan"] = "Foto profil berhasil dihapus dan dikembalikan ke ikon bawaan.";
            $_SESSION["flash_kelas"] = "bg-success-container";
        } else {
            $_SESSION["flash_pesan"] = "Saat ini Anda sudah menggunakan ikon bawaan.";
            $_SESSION["flash_kelas"] = "bg-error-container";
        }

        header("Location: profil.php");
        exit;
    }
}

// Siapkan path foto profil untuk profil.xhtml
$rawFoto  = ($kolomFoto !== null) ? trim($pengguna[$kolomFoto] ?? "") : "";
$namaFoto = $rawFoto !== "" ? basename($rawFoto) : "";
$pathFoto = __DIR__ . "/uploads/profil/" . $namaFoto;

if ($namaFoto !== "" && is_file($pathFoto)) {
    $urlFotoProfil = "uploads/profil/" . rawurlencode($namaFoto) . "?v=" . filemtime($pathFoto);
} else {
    $urlFotoProfil = "";
}

// Peran pengguna
$peranUser = strtolower($pengguna["peran"] ?? "mahasiswa");
$peranTampil = "Mahasiswa";
$deskripsiPeran = "Peminjam Ruangan Kampus";

if ($peranUser === "admin") {
    $peranTampil = "Admin";
    $deskripsiPeran = "Administrator Sistem CampusSpace";
} elseif ($peranUser === "dosen") {
    $peranTampil = "Dosen";
    $deskripsiPeran = "Dosen Peminjam Ruangan Kampus";
}

// Muat template XHTML
$html = file_get_contents(__DIR__ . "/profil.xhtml");

if ($html === false) {
    http_response_code(500);
    exit("Template profil tidak ditemukan.");
}

if ($pesan !== "") {
    $html = str_replace(["<!-- PESAN_START -->", "<!-- PESAN_END -->"], "", $html);
} else {
    $html = preg_replace('/<!-- PESAN_START -->.*?<!-- PESAN_END -->/s', "", $html);
}

$html = strtr($html, [
    "{{PERAN}}"           => aman($peranTampil),
    "{{DESKRIPSI_PERAN}}" => aman($deskripsiPeran),
    "{{CSRF_TOKEN}}"      => aman($_SESSION["csrf_token"]),
    "{{KELAS_PESAN}}"     => aman($kelasPesan),
    "{{PESAN}}"           => aman($pesan),
    "{{FOTO_PROFIL}}"     => aman($urlFotoProfil),
    "{{NAMA_LENGKAP}}"    => aman($pengguna["nama_lengkap"] ?? ""),
    "{{NOMOR_IDENTITAS}}" => aman($kolomNim !== null ? ($pengguna[$kolomNim] ?? "") : ""),
    "{{EMAIL}}"           => aman($pengguna["email"] ?? ""),
    "{{NO_TELEPON}}"      => aman($kolomTelp !== null ? ($pengguna[$kolomTelp] ?? "") : ""),
    "{{PROGRAM_STUDI}}"   => aman($kolomProdi !== null ? ($pengguna[$kolomProdi] ?? "") : "")
]);

echo $html;