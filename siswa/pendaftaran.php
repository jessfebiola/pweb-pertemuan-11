
<?php
session_start();
include("../config.php");

// Proteksi halaman siswa
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'siswa') {
    header("Location: ../login.php");
    exit;
}

$error = "";

// Mengambil daftar jurusan aktif
$jurusan_query = mysqli_query(
    $db,
    "SELECT id_jurusan, nama_jurusan
     FROM jurusan
     WHERE status_aktif = 1
     ORDER BY nama_jurusan ASC"
);

if (!$jurusan_query) {
    die("Gagal mengambil data jurusan: " . mysqli_error($db));
}

if (isset($_POST['daftar'])) {
    $id_user = $_SESSION['user_id'];

    $nisn = trim($_POST['nisn']);
    $nama_lengkap = trim($_POST['nama_lengkap']);
    $jenis_kelamin = $_POST['jenis_kelamin'];
    $tempat_lahir = trim($_POST['tempat_lahir']);
    $tanggal_lahir = $_POST['tanggal_lahir'];
    $alamat = trim($_POST['alamat']);
    $agama = trim($_POST['agama']);
    $asal_sekolah = trim($_POST['asal_sekolah']);
    $no_hp = trim($_POST['no_hp']);
    $id_jurusan = (int) $_POST['id_jurusan'];
    $tahun_ajaran = trim($_POST['tahun_ajaran']);

    // Validasi input
    if (
        $nama_lengkap === "" ||
        !in_array($jenis_kelamin, ['L', 'P'], true) ||
        $alamat === "" ||
        $asal_sekolah === "" ||
        $id_jurusan <= 0 ||
        $tahun_ajaran === ""
    ) {
        $error = "Mohon lengkapi seluruh data yang wajib diisi.";
    } else {
        // Memastikan jurusan tersedia dan aktif
        $cek_jurusan = mysqli_prepare(
            $db,
            "SELECT id_jurusan FROM jurusan
             WHERE id_jurusan = ? AND status_aktif = 1"
        );

        mysqli_stmt_bind_param($cek_jurusan, "i", $id_jurusan);
        mysqli_stmt_execute($cek_jurusan);
        $hasil_jurusan = mysqli_stmt_get_result($cek_jurusan);

        if (mysqli_num_rows($hasil_jurusan) === 0) {
            $error = "Jurusan yang dipilih tidak tersedia.";
        }

        mysqli_stmt_close($cek_jurusan);

        if ($error === "") {
            mysqli_begin_transaction($db);

            try {
                // Mengecek apakah biodata siswa sudah pernah dibuat
                $cek_siswa = mysqli_prepare(
                    $db,
                    "SELECT id_siswa FROM siswa WHERE id_user = ?"
                );

                mysqli_stmt_bind_param($cek_siswa, "i", $id_user);
                mysqli_stmt_execute($cek_siswa);
                $hasil_siswa = mysqli_stmt_get_result($cek_siswa);
                $siswa = mysqli_fetch_assoc($hasil_siswa);

                mysqli_stmt_close($cek_siswa);

                if ($siswa) {
                    $id_siswa = $siswa['id_siswa'];

                    // Memperbarui biodata yang sudah ada
                    $update = mysqli_prepare(
                        $db,
                        "UPDATE siswa SET
                            nisn = NULLIF(?, ''),
                            nama_lengkap = ?,
                            jenis_kelamin = ?,
                            tempat_lahir = ?,
                            tanggal_lahir = NULLIF(?, ''),
                            alamat = ?,
                            agama = ?,
                            asal_sekolah = ?,
                            no_hp = ?
                         WHERE id_siswa = ?"
                    );

                    mysqli_stmt_bind_param(
                        $update,
                        "sssssssssi",
                        $nisn,
                        $nama_lengkap,
                        $jenis_kelamin,
                        $tempat_lahir,
                        $tanggal_lahir,
                        $alamat,
                        $agama,
                        $asal_sekolah,
                        $no_hp,
                        $id_siswa
                    );

                    if (!mysqli_stmt_execute($update)) {
                        throw new Exception(mysqli_stmt_error($update));
                    }

                    mysqli_stmt_close($update);

                } else {
                    // Menyimpan biodata siswa baru
                    $insert_siswa = mysqli_prepare(
                        $db,
                        "INSERT INTO siswa (
                            id_user, nisn, nama_lengkap,
                            jenis_kelamin, tempat_lahir,
                            tanggal_lahir, alamat, agama,
                            asal_sekolah, no_hp
                        ) VALUES (
                            ?, NULLIF(?, ''), ?, ?, ?, NULLIF(?, ''),
                            ?, ?, ?, ?
                        )"
                    );

                    mysqli_stmt_bind_param(
                        $insert_siswa,
                        "isssssssss",
                        $id_user,
                        $nisn,
                        $nama_lengkap,
                        $jenis_kelamin,
                        $tempat_lahir,
                        $tanggal_lahir,
                        $alamat,
                        $agama,
                        $asal_sekolah,
                        $no_hp
                    );

                    if (!mysqli_stmt_execute($insert_siswa)) {
                        throw new Exception(mysqli_stmt_error($insert_siswa));
                    }

                    $id_siswa = mysqli_insert_id($db);
                    mysqli_stmt_close($insert_siswa);
                }

                // Menyimpan data pendaftaran
                $insert_pendaftaran = mysqli_prepare(
                    $db,
                    "INSERT INTO pendaftaran (
                        id_siswa, id_jurusan, tahun_ajaran
                    ) VALUES (?, ?, ?)"
                );

                mysqli_stmt_bind_param(
                    $insert_pendaftaran,
                    "iis",
                    $id_siswa,
                    $id_jurusan,
                    $tahun_ajaran
                );

                if (!mysqli_stmt_execute($insert_pendaftaran)) {
                    if (mysqli_stmt_errno($insert_pendaftaran) === 1062) {
                        throw new Exception(
                            "Kamu sudah mendaftar untuk tahun ajaran tersebut."
                        );
                    }

                    throw new Exception(mysqli_stmt_error($insert_pendaftaran));
                }

                mysqli_stmt_close($insert_pendaftaran);

                mysqli_commit($db);

                header("Location: index.php?status=pendaftaran_sukses");
                exit;

            } catch (Exception $e) {
                mysqli_rollback($db);
                $error = $e->getMessage();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Formulir Pendaftaran - PPDB SMK Coding</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=2">

    <style>
        .form-section {
            padding: 45px 20px;
        }

        .form-container {
            max-width: 750px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            box-sizing: border-box;
            padding: 12px 15px;
            border: 1px solid #d5deeb;
            border-radius: 9px;
            font-size: 15px;
            font-family: Arial, sans-serif;
        }

        .form-group textarea {
            resize: vertical;
        }

        .form-group select {
            background: white;
        }

        .form-label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
        }

        .required {
            color: #d93025;
        }

        .form-note {
            color: #718096;
            font-size: 13px;
            margin-top: 5px;
        }
    </style>
</head>

<body>

<nav class="navbar">
    <div class="container nav-content">
        <div class="logo">SMK <span>CODING.</span></div>

        <ul class="nav-links">
            <li>
                <a href="index.php">Dashboard</a>
            </li>
            <li>
                <a href="../logout.php" class="nav-login">Logout</a>
            </li>
        </ul>
    </div>
</nav>

<section class="form-section">
    <div class="form-container">

        <div class="form-heading">
            <h1>Formulir Pendaftaran</h1>
            <p>Lengkapi biodata dan pilih jurusan yang kamu inginkan.</p>
        </div>

        <?php if ($error !== ""): ?>
            <p style="color: red; text-align: center; margin-bottom: 20px;">
                <?php echo htmlspecialchars($error); ?>
            </p>
        <?php endif; ?>

        <form method="POST" action="pendaftaran.php">

            <div class="form-group">
                <label class="form-label">NISN</label>
                <input type="text" name="nisn"
                    maxlength="20"
                    value="<?php echo htmlspecialchars($_POST['nisn'] ?? ''); ?>"
                    placeholder="Masukkan NISN">
                <p class="form-note">Opsional, jika belum memiliki NISN boleh dikosongkan.</p>
            </div>

            <div class="form-group">
                <label class="form-label">
                    Nama Lengkap <span class="required">*</span>
                </label>
                <input type="text" name="nama_lengkap"
                    value="<?php echo htmlspecialchars($_POST['nama_lengkap'] ?? ''); ?>"
                    required placeholder="Masukkan nama lengkap">
            </div>

            <div class="form-group">
                <label class="form-label">
                    Jenis Kelamin <span class="required">*</span>
                </label>
                <select name="jenis_kelamin" required>
                    <option value="">-- Pilih Jenis Kelamin --</option>
                    <option value="L" <?php echo (($_POST['jenis_kelamin'] ?? '') === 'L') ? 'selected' : ''; ?>>Laki-laki</option>
                    <option value="P" <?php echo (($_POST['jenis_kelamin'] ?? '') === 'P') ? 'selected' : ''; ?>>Perempuan</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label">Tempat Lahir</label>
                <input type="text" name="tempat_lahir"
                    value="<?php echo htmlspecialchars($_POST['tempat_lahir'] ?? ''); ?>"
                    placeholder="Masukkan tempat lahir">
            </div>

            <div class="form-group">
                <label class="form-label">Tanggal Lahir</label>
                <input type="date" name="tanggal_lahir"
                    value="<?php echo htmlspecialchars($_POST['tanggal_lahir'] ?? ''); ?>">
            </div>

            <div class="form-group">
                <label class="form-label">
                    Alamat <span class="required">*</span>
                </label>
                <textarea name="alamat" rows="4" required
                    placeholder="Masukkan alamat lengkap"><?php echo htmlspecialchars($_POST['alamat'] ?? ''); ?></textarea>
            </div>

            <div class="form-group">
                <label class="form-label">Agama</label>
                <select name="agama">
                    <option value="">-- Pilih Agama --</option>
                    <?php
                    $agama_list = ['Islam', 'Kristen', 'Katolik', 'Hindu', 'Buddha', 'Konghucu'];
                    foreach ($agama_list as $agama_option):
                    ?>
                        <option value="<?php echo $agama_option; ?>"
                            <?php echo (($_POST['agama'] ?? '') === $agama_option) ? 'selected' : ''; ?>>
                            <?php echo $agama_option; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label">
                    Asal Sekolah <span class="required">*</span>
                </label>
                <input type="text" name="asal_sekolah"
                    value="<?php echo htmlspecialchars($_POST['asal_sekolah'] ?? ''); ?>"
                    required placeholder="Masukkan asal sekolah">
            </div>

            <div class="form-group">
                <label class="form-label">Nomor HP</label>
                <input type="tel" name="no_hp"
                    value="<?php echo htmlspecialchars($_POST['no_hp'] ?? ''); ?>"
                    placeholder="Contoh: 081234567890">
            </div>

            <div class="form-group">
                <label class="form-label">
                    Pilihan Jurusan <span class="required">*</span>
                </label>
                <select name="id_jurusan" required>
                    <option value="">-- Pilih Jurusan --</option>

                    <?php while ($jurusan = mysqli_fetch_assoc($jurusan_query)): ?>
                        <option value="<?php echo $jurusan['id_jurusan']; ?>"
                            <?php echo (($_POST['id_jurusan'] ?? '') == $jurusan['id_jurusan']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($jurusan['nama_jurusan']); ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label">
                    Tahun Ajaran <span class="required">*</span>
                </label>
                <input type="text" name="tahun_ajaran"
                    value="<?php echo htmlspecialchars($_POST['tahun_ajaran'] ?? ''); ?>"
                    placeholder="Contoh: 2027/2028"
                    pattern="[0-9]{4}/[0-9]{4}"
                    required>
            </div>

            <div class="form-actions">
                <button type="submit" name="daftar" class="btn-submit">
                    Kirim Pendaftaran
                </button>
            </div>

            <p style="text-align: center; margin-top: 20px;">
                <a href="index.php">Kembali ke Dashboard</a>
            </p>

        </form>
    </div>
</section>

</body>
</html>
