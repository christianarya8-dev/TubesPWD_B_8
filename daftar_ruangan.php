<?php
session_start();

require_once __DIR__ . "/config/database.php";

// Fungsi untuk mengamankan tampilan teks
function aman($nilai) {
    return htmlspecialchars((string)$nilai, ENT_QUOTES, "UTF-8");
}

// Periksa apakah pengguna adalah admin
$admin = false;

if (isset($_SESSION["id_pengguna"])) {
    $cekAdmin =$koneksi->prepare(
        "SELECT peran
         FROM pengguna
         WHERE id_pengguna = ?"
    );

    $cekAdmin->execute([
        (int)$_SESSION["id_pengguna"]
    ]);

    $admin = ($cekAdmin->fetchColumn() === "admin");
}

// Siapkan token CSRF untuk admin
if ($admin && empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Mengambil daftar ruangan aktif beserta gedung dan fasilitas
$sql = "SELECT
            r.id_ruangan,
            r.kode_ruangan,
            r.nama_ruangan,
            r.kapasitas,
            g.nama_gedung,
            COALESCE(
                GROUP_CONCAT(f.nama_fasilitas ORDER BY f.nama_fasilitas SEPARATOR ', '),
                '-'
            ) AS daftar_fasilitas
        FROM ruangan r
        INNER JOIN gedung g
            ON r.id_gedung = g.id_gedung
        LEFT JOIN fasilitas_ruangan fr
            ON r.id_ruangan = fr.id_ruangan
        LEFT JOIN fasilitas f
            ON fr.id_fasilitas = f.id_fasilitas
        WHERE r.status_ruangan = 'aktif'
        GROUP BY
            r.id_ruangan,
            r.kode_ruangan,
            r.nama_ruangan,
            r.kapasitas,
            g.nama_gedung
        ORDER BY r.id_ruangan ASC";

$query = $koneksi->query($sql);
$dataRuangan =$query->fetchAll(PDO::FETCH_ASSOC);

$csrfToken = $admin ? aman($_SESSION["csrf_token"]) : "";
$kolomHeaderAdmin =$admin ? '<th scope="col" class="px-gutter-md py-3 font-label text-label-md text-on-surface-variant text-right">Aksi</th>' : "";
$colspanKosong =$admin ? 6 : 5;

// Susun baris tabel ruangan
$barisTabelHtml = "";

if (empty($dataRuangan)) {$barisTabelHtml = '
    <tr>
      <td colspan="' . $colspanKosong . '" class="px-gutter-lg py-gutter-xl text-center">
        <div class="flex flex-col items-center justify-center gap-gutter-sm">
          <span class="material-symbols-outlined text-headline-lg text-outline" aria-hidden="true">meeting_room</span>
          <p class="font-body text-body-md text-on-surface-variant">Belum ada data ruangan yang tersedia.</p>
        </div>
      </td>
    </tr>';
} else {
    foreach ($dataRuangan as$ruangan) {
        $idRuangan = (int)$ruangan["id_ruangan"];
        $kodeRuangan = aman($ruangan["kode_ruangan"]);
        $namaRuangan = aman($ruangan["nama_ruangan"]);
        $namaGedung = aman($ruangan["nama_gedung"]);
        $kapasitas = (int)$ruangan["kapasitas"];
        $daftarFasilitasRaw =$ruangan["daftar_fasilitas"] ?? "-";

        // Tampilkan fasilitas dalam bentuk tag badge rapi
        $fasilitasHtml = '<span class="font-body text-body-md text-on-surface-variant">-</span>';
        if ($daftarFasilitasRaw !== "-" && trim($daftarFasilitasRaw) !== "") {
            $itemFasilitas = explode(", ", $daftarFasilitasRaw);$chips = [];
            foreach ($itemFasilitas as $item) {$chips[] = '<span class="inline-flex items-center px-2 py-0.5 rounded bg-secondary-container text-on-secondary-container font-label text-label-md">' . aman($item) . '</span>';
            }
            $fasilitasHtml = '<div class="flex flex-wrap gap-1">' . implode("", $chips) . '</div>';
        }

        $kolomAksiAdmin = "";
        if ($admin) {$kolomAksiAdmin = '
                <td class="px-gutter-md py-3.5 text-right whitespace-nowrap">
                    <div class="inline-flex items-center justify-end gap-2">
                        <a href="edit_ruangan.php?id=' . $idRuangan . '" class="inline-flex items-center gap-1 px-3 py-1.5 rounded border border-outline-variant bg-surface-container-lowest text-on-surface font-label text-label-md hover:border-primary hover:text-primary transition-colors duration-state-change">
                            <span class="material-symbols-outlined text-label-lg" aria-hidden="true">edit</span>
                            <span>Edit</span>
                        </a>
                        <form method="post"
                              action="hapus_ruangan.php"
                              class="inline m-0"
                              onsubmit="return confirm(\'Yakin ingin menonaktifkan ruangan ini?\');">
                            <input type="hidden" name="csrf_token" value="' . $csrfToken . '" />
                            <input type="hidden" name="id" value="' . $idRuangan . '" />
                            <button type="submit" class="inline-flex items-center gap-1 px-3 py-1.5 rounded border border-error/30 bg-error-container/50 text-on-error-container font-label text-label-md hover:bg-error hover:text-on-error transition-colors duration-state-change">
                                <span class="material-symbols-outlined text-label-lg" aria-hidden="true">delete</span>
                                <span>Hapus</span>
                            </button>
                        </form>
                    </div>
                </td>';
        }

        $barisTabelHtml .= '
            <tr class="room-row border-b border-outline-variant last:border-b-0 hover:bg-surface-container-low/60 transition-colors duration-state-change"
                data-building="' . $namaGedung . '"
                data-search="' . strtolower($kodeRuangan . ' ' . $namaRuangan . ' ' .$namaGedung) . '">
                <td class="px-gutter-md py-3.5 font-mono text-mono-md text-primary whitespace-nowrap">' . $kodeRuangan . '</td>
                <td class="px-gutter-md py-3.5 font-label text-label-lg text-on-surface">' . $namaRuangan . '</td>
                <td class="px-gutter-md py-3.5 font-body text-body-md text-on-surface-variant whitespace-nowrap">' . $namaGedung . '</td>
                <td class="px-gutter-md py-3.5 font-body text-body-md text-on-surface whitespace-nowrap tabular-nums">' . $kapasitas . ' orang</td>
                <td class="px-gutter-md py-3.5">' . $fasilitasHtml . '</td>
                ' . $kolomAksiAdmin . '
            </tr>';
    }

    // Baris cadangan saat hasil filter/pencarian kosong
    $barisTabelHtml .= '
    <tr id="no-match-row" class="hidden">
      <td colspan="' . $colspanKosong . '" class="px-gutter-lg py-gutter-xl text-center">
        <div class="flex flex-col items-center justify-center gap-gutter-sm">
          <span class="material-symbols-outlined text-headline-lg text-outline" aria-hidden="true">search_off</span>
          <p class="font-body text-body-md text-on-surface-variant">Tidak ada ruangan yang cocok dengan pencarian atau filter gedung.</p>
        </div>
      </td>
    </tr>';
}

// Muat template HTML
$html = file_get_contents(__DIR__ . "/daftar_ruangan.xhtml");

if ($html === false) {
    http_response_code(500);
    exit("Template daftar ruangan tidak ditemukan.");
}

// Tampilkan atau sembunyikan tombol + Tambah Ruangan khusus admin
if ($admin) {
    $html = str_replace(["<!-- ADMIN_START -->", "<!-- ADMIN_END -->"], "", $html);
} else {
    $html = preg_replace('/<!-- ADMIN_START -->.*?<!-- ADMIN_END -->/s', "", $html);
}

// Isi placeholder ke template HTML
$html = strtr($html, [
    "{{KOLOM_HEADER_ADMIN}}" => $kolomHeaderAdmin,
    "{{DAFTAR_BARIS}}" => $barisTabelHtml
]);

echo $html;