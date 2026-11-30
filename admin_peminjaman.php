<?php
session_start();
require_once __DIR__ . "/config/database.php";

// Hanya admin yang boleh masuk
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

// Proses persetujuan atau penolakan
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";

    if (!is_string($token) || !hash_equals($_SESSION["csrf_token"], $token)) {
        http_response_code(403);
        exit("Permintaan tidak valid.");
    }

    $id = filter_input(
        INPUT_POST,
        "id_peminjaman",
        FILTER_VALIDATE_INT
    );

    $aksi = $_POST["aksi"] ?? "";
    $catatan = trim($_POST["catatan_admin"] ?? "");

    if (!$id) {
        $pesan = "Data permintaan tidak valid.";
        $tipePesan = "error";
    } elseif (!in_array($aksi, ["approved", "rejected"], true)) {
        $pesan = "Aksi persetujuan tidak valid.";
        $tipePesan = "error";
    } elseif (strlen($catatan) > 1000) {
        $pesan = "Catatan admin maksimal 1000 karakter.";
        $tipePesan = "error";
    } else {
        try {
            $cari = $koneksi->prepare(
                "SELECT id_ruangan
                 FROM peminjaman
                 WHERE id_peminjaman = ?"
            );
            $cari->execute([$id]);
            $idRuangan = $cari->fetchColumn();

            if (!$idRuangan) {
                throw new RuntimeException("Pengajuan tidak ditemukan.");
            }

            $koneksi->beginTransaction();

            $kunciRuang = $koneksi->prepare(
                "SELECT id_ruangan
                 FROM ruangan
                 WHERE id_ruangan = ?
                 FOR UPDATE"
            );
            $kunciRuang->execute([$idRuangan]);

            if (!$kunciRuang->fetchColumn()) {
                throw new RuntimeException("Ruangan tidak ditemukan.");
            }

            $kunci = $koneksi->prepare(
                "SELECT *
                 FROM peminjaman
                 WHERE id_peminjaman = ?
                 FOR UPDATE"
            );
            $kunci->execute([$id]);
            $data = $kunci->fetch(PDO::FETCH_ASSOC);

            if (!$data) {
                throw new RuntimeException("Pengajuan tidak ditemukan.");
            }

            if ($data["status_peminjaman"] !== "pending") {
                throw new RuntimeException("Pengajuan sudah diproses atau berubah.");
            }

            if ((int)$data["id_ruangan"] !== (int)$idRuangan) {
                throw new RuntimeException("Data ruangan pengajuan tidak sesuai.");
            }

            if ($aksi === "approved") {
                $cek = $koneksi->prepare(
                    "SELECT COUNT(*)
                     FROM peminjaman
                     WHERE id_ruangan = ?
                       AND tanggal = ?
                       AND id_peminjaman <> ?
                       AND status_peminjaman = 'approved'
                       AND jam_mulai < ?
                       AND jam_selesai > ?"
                );

                $cek->execute([
                    $data["id_ruangan"],
                    $data["tanggal"],
                    $id,
                    $data["jam_selesai"],
                    $data["jam_mulai"]
                ]);

                if ((int)$cek->fetchColumn() > 0) {
                    throw new RuntimeException("Jadwal bentrok dengan peminjaman disetujui.");
                }
            }

            $ubah = $koneksi->prepare(
                "UPDATE peminjaman
                 SET status_peminjaman = ?,
                     catatan_admin = ?
                 WHERE id_peminjaman = ?
                   AND status_peminjaman = 'pending'"
            );

            $ubah->execute([
                $aksi,
                $catatan,
                $id
            ]);

            $koneksi->commit();

            header("Location: admin_peminjaman.php?hasil=berhasil");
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
            $pesan = "Gagal memproses pengajuan.";
            $tipePesan = "error";
        }
    }
}

if (isset($_GET["hasil"]) && $_GET["hasil"] === "berhasil") {
    $pesan = "Status peminjaman berhasil diperbarui.";
    $tipePesan = "sukses";
}

// Ambil seluruh pengajuan peminjaman
$sql = "SELECT
            p.id_peminjaman,
            u.nama_lengkap,
            u.nomor_identitas,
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
        JOIN pengguna u
            ON p.id_pengguna = u.id_pengguna
        JOIN ruangan r
            ON p.id_ruangan = r.id_ruangan
        JOIN gedung g
            ON r.id_gedung = g.id_gedung
        ORDER BY
            CASE WHEN p.status_peminjaman = 'pending' THEN 0 ELSE 1 END,
            p.tanggal DESC,
            p.id_peminjaman DESC";

$semuaPeminjaman = $koneksi->query($sql)->fetchAll(PDO::FETCH_ASSOC);

// Hitung jumlah per status untuk tab
$jumlahStatus = [
    "semua" => count($semuaPeminjaman),
    "pending" => 0,
    "approved" => 0,
    "rejected" => 0,
    "cancelled" => 0
];

foreach ($semuaPeminjaman as $item) {
    $st = $item["status_peminjaman"];
    if (isset($jumlahStatus[$st])) {
        $jumlahStatus[$st]++;
    }
}

$filterAktif = $_GET["status"] ?? "semua";
if (!array_key_exists($filterAktif, $jumlahStatus)) {
    $filterAktif = "semua";
}

$csrfToken = aman($_SESSION["csrf_token"]);
$barisTabelHtml = "";

if (empty($semuaPeminjaman)) {
    $barisTabelHtml = '
        <tr>
            <td colspan="6" class="px-gutter-lg py-gutter-xl text-center">
                <div class="flex flex-col items-center justify-center gap-gutter-sm">
                    <span class="material-symbols-outlined text-headline-lg text-outline" aria-hidden="true">inbox</span>
                    <p class="font-body text-body-md text-on-surface-variant" data-design-text-token="body-md">Belum ada pengajuan peminjaman yang masuk.</p>
                </div>
            </td>
        </tr>';
} else {
    foreach ($semuaPeminjaman as $p) {
        $idPeminjaman = (int)$p["id_peminjaman"];
        $namaPeminjam = aman($p["nama_lengkap"]);
        $nimPeminjam = aman($p["nomor_identitas"] ?? "");
        $kodeRuangan = aman($p["kode_ruangan"]);
        $namaRuangan = aman($p["nama_ruangan"]);
        $namaGedung = aman($p["nama_gedung"]);
        $tanggal = aman($p["tanggal"]);
        $jamMulai = aman(substr($p["jam_mulai"], 0, 5));
        $jamSelesai = aman(substr($p["jam_selesai"], 0, 5));
        $keperluan = aman($p["keperluan"]);
        $jumlahPeserta = (int)$p["jumlah_peserta"];
        $statusRaw = $p["status_peminjaman"];
        $catatanRaw = trim((string)($p["catatan_admin"] ?? ""));
        $catatanAdmin = aman($catatanRaw);

        $hiddenClass = ($filterAktif !== "semua" && $filterAktif !== $statusRaw) ? " hidden" : "";

        if ($statusRaw === "approved") {
            $badgeHtml = '
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-success-container text-on-success-container font-label text-label-md">
                    <span class="material-symbols-outlined text-label-lg" aria-hidden="true">check_circle</span>
                    <span>Approved</span>
                </span>';
        } elseif ($statusRaw === "rejected") {
            $badgeHtml = '
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-error-container text-on-error-container font-label text-label-md">
                    <span class="material-symbols-outlined text-label-lg" aria-hidden="true">cancel</span>
                    <span>Rejected</span>
                </span>';
        } elseif ($statusRaw === "cancelled") {
            $badgeHtml = '
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-surface-container text-on-surface-variant font-label text-label-md">
                    <span class="material-symbols-outlined text-label-lg" aria-hidden="true">block</span>
                    <span>Dibatalkan</span>
                </span>';
        } else {
            $badgeHtml = '
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-warning-container text-on-warning-container font-label text-label-md">
                    <span class="material-symbols-outlined text-label-lg" aria-hidden="true">schedule</span>
                    <span>Pending</span>
                </span>';
        }

        $judulModal = aman(
            $p["nama_ruangan"] . " · " . $p["nama_lengkap"]
            . " (" . $p["tanggal"] . " " . substr($p["jam_mulai"], 0, 5)
            . "-" . substr($p["jam_selesai"], 0, 5) . ")"
        );

        if ($statusRaw === "pending") {
            $kolomAksi = '
                <div class="inline-flex items-center justify-end gap-gutter-xs">
                    <button type="button"
                            data-id="' . $idPeminjaman . '"
                            data-title="' . $judulModal . '"
                            data-action="approved"
                            onclick="openDecisionFromBtn(this)"
                            class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-success text-on-success font-label text-label-md hover:opacity-90 transition-opacity">
                        <span class="material-symbols-outlined text-body-md" aria-hidden="true">check</span>
                        <span>Setujui</span>
                    </button>
                    <button type="button"
                            data-id="' . $idPeminjaman . '"
                            data-title="' . $judulModal . '"
                            data-action="rejected"
                            onclick="openDecisionFromBtn(this)"
                            class="inline-flex items-center gap-1 px-3 py-1.5 rounded bg-error text-on-error font-label text-label-md hover:opacity-90 transition-opacity">
                        <span class="material-symbols-outlined text-body-md" aria-hidden="true">close</span>
                        <span>Tolak</span>
                    </button>
                </div>';
        } else {
            $kolomAksi = '<span class="font-body text-label-md text-on-surface-variant">' . ($catatanAdmin !== "" ? $catatanAdmin : "-") . '</span>';
        }

        $subPeminjam = $nimPeminjam !== ""
            ? '<span class="font-mono text-label-md text-on-surface-variant">' . $nimPeminjam . '</span>'
            : '';

        $barisTabelHtml .= '
            <tr data-status="' . aman($statusRaw) . '" class="booking-row border-b border-outline-variant last:border-b-0 hover:bg-surface-container-low/50 transition-colors' . $hiddenClass . '">
                <td class="px-gutter-md py-3.5 align-top">
                    <div class="flex flex-col gap-0.5">
                        <span class="font-label text-label-lg text-on-surface">' . $namaPeminjam . '</span>
                        ' . $subPeminjam . '
                    </div>
                </td>
                <td class="px-gutter-md py-3.5 align-top">
                    <div class="flex flex-col gap-0.5">
                        <span class="font-label text-label-lg text-on-surface">' . $namaRuangan . '</span>
                        <span class="font-body text-label-md text-on-surface-variant">' . $kodeRuangan . ' · ' . $namaGedung . '</span>
                    </div>
                </td>
                <td class="px-gutter-md py-3.5 align-top">
                    <div class="flex flex-col gap-0.5 tabular-nums">
                        <span class="font-label text-label-lg text-on-surface">' . $tanggal . '</span>
                        <span class="font-mono text-mono-md text-on-surface-variant">' . $jamMulai . ' – ' . $jamSelesai . '</span>
                    </div>
                </td>
                <td class="px-gutter-md py-3.5 align-top max-w-[260px]">
                    <div class="flex flex-col gap-0.5">
                        <p class="font-body text-body-md text-on-surface break-words">' . $keperluan . '</p>
                        <span class="font-body text-label-md text-on-surface-variant tabular-nums">' . $jumlahPeserta . ' peserta</span>
                    </div>
                </td>
                <td class="px-gutter-md py-3.5 align-top">' . $badgeHtml . '</td>
                <td class="px-gutter-md py-3.5 align-top text-right">' . $kolomAksi . '</td>
            </tr>';
    }
}

$kelasTabAktif = "status-tab inline-flex items-center gap-gutter-xs px-3.5 py-2 rounded-full bg-primary text-on-primary font-label text-label-md";
$kelasTabNonaktif = "status-tab inline-flex items-center gap-gutter-xs px-3.5 py-2 rounded-full bg-surface-container-lowest border border-outline-variant text-on-surface-variant hover:bg-surface-container-low font-label text-label-md";

$html = file_get_contents(__DIR__ . "/admin_peminjaman.xhtml");

if ($html === false) {
    http_response_code(500);
    exit("Template admin peminjaman tidak ditemukan.");
}

if ($pesan !== "") {
    $html = str_replace(["<!-- PESAN_START -->", "<!-- PESAN_END -->"], "", $html);
} else {
    $html = preg_replace('/<!-- PESAN_START -->.*?<!-- PESAN_END -->/s', "", $html);
}

$html = strtr($html, [
    "{{CSRF_TOKEN}}"     => $csrfToken,
    "{{PESAN}}"          => aman($pesan),
    "{{KELAS_PESAN}}"    => $tipePesan === "error"
        ? "bg-error-container text-on-error-container border border-error/30"
        : "bg-success-container text-on-success-container border border-success/30",
    "{{TAB_SEMUA}}"      => $filterAktif === "semua" ? $kelasTabAktif : $kelasTabNonaktif,
    "{{TAB_PENDING}}"    => $filterAktif === "pending" ? $kelasTabAktif : $kelasTabNonaktif,
    "{{TAB_APPROVED}}"   => $filterAktif === "approved" ? $kelasTabAktif : $kelasTabNonaktif,
    "{{TAB_REJECTED}}"   => $filterAktif === "rejected" ? $kelasTabAktif : $kelasTabNonaktif,
    "{{TAB_CANCELLED}}"  => $filterAktif === "cancelled" ? $kelasTabAktif : $kelasTabNonaktif,
    "{{ARIA_SEMUA}}"     => $filterAktif === "semua" ? "true" : "false",
    "{{ARIA_PENDING}}"   => $filterAktif === "pending" ? "true" : "false",
    "{{ARIA_APPROVED}}"  => $filterAktif === "approved" ? "true" : "false",
    "{{ARIA_REJECTED}}"  => $filterAktif === "rejected" ? "true" : "false",
    "{{ARIA_CANCELLED}}" => $filterAktif === "cancelled" ? "true" : "false",
    "{{JML_SEMUA}}"      => (string)$jumlahStatus["semua"],
    "{{JML_PENDING}}"    => (string)$jumlahStatus["pending"],
    "{{JML_APPROVED}}"   => (string)$jumlahStatus["approved"],
    "{{JML_REJECTED}}"   => (string)$jumlahStatus["rejected"],
    "{{JML_CANCELLED}}"  => (string)$jumlahStatus["cancelled"],
    "{{DAFTAR_BARIS}}"   => $barisTabelHtml
]);

echo $html;