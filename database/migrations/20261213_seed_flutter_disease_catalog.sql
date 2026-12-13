INSERT INTO disease_catalog (disease_name, cause, prevention, recommendation, image_path)
SELECT
    'Blas Padi',
    'Jamur penyebab: Blas disebabkan oleh Magnaporthe oryzae yang dapat menyerang daun dan bagian tanaman lainnya.
Kondisi lingkungan: Kelembapan tinggi dan daun yang lama basah dapat mendukung perkembangan penyakit.',
    'Gunakan varietas tahan: Pilih varietas yang sesuai dan direkomendasikan untuk wilayah setempat.
Jaga kesehatan tanaman: Gunakan benih sehat, pemupukan berimbang, dan pantau pertanaman secara berkala.',
    'Gunakan varietas tahan, benih sehat, pemupukan berimbang, dan pantau tanaman secara rutin. Konsultasikan penggunaan fungisida dengan penyuluh setempat.
Periksa gejala: Amati bercak pada daun dan bagian tanaman lain, lalu catat perkembangannya.
Konsultasikan pengendalian: Gunakan fungisida hanya sesuai label dan anjuran penyuluh pertanian setempat.',
    'local:disease-catalog/b29ab449e3c357800928165a7448c165.jpg'
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM disease_catalog WHERE LOWER(TRIM(disease_name)) = LOWER('Blas Padi')
);

INSERT INTO disease_catalog (disease_name, cause, prevention, recommendation, image_path)
SELECT
    'Bercak Coklat',
    'Jamur penyebab: Penyakit bercak cokelat disebabkan oleh Cochliobolus miyabeanus (sinonim: Bipolaris oryzae atau Helminthosporium oryzae).
Kekurangan unsur hara: Tanah yang miskin Kalium (K), Silika (Si), atau Nitrogen (N) dapat melemahkan daun dan membuatnya lebih rentan.
Kelembapan dan suhu: Daun yang lama basah, kelembapan tinggi, dan suhu hangat dapat mendukung perkembangan jamur.
Sumber infeksi: Benih atau sisa tanaman yang terinfeksi dapat menjadi sumber penyebaran penyakit.
Pertanaman terlalu rapat: Sirkulasi udara yang buruk membuat daun lebih lama lembap.',
    'Gunakan benih sehat dan varietas yang sesuai: Pilih benih bersertifikat dan varietas yang direkomendasikan untuk kondisi setempat.
Pemupukan berimbang: Berikan unsur hara sesuai kebutuhan tanaman dan hasil pengujian tanah; hindari pemupukan berlebihan.
Atur jarak tanam: Jaga jarak tanam agar sirkulasi udara baik dan daun tidak terus-menerus lembap.
Jaga kebersihan lahan: Bersihkan gulma dan sisa tanaman terinfeksi sesuai anjuran setempat.
Pantau tanaman: Periksa daun secara berkala, terutama setelah cuaca lembap atau hujan.',
    'Pilih benih sehat: Gunakan benih sehat dan lakukan perlakuan benih hanya mengikuti petunjuk resmi.
Perbaiki budidaya: Atur pemupukan, jarak tanam, dan pengairan agar tanaman tumbuh sehat dan daun tidak lama basah.
Sanitasi lahan: Kelola sisa tanaman terinfeksi sesuai saran penyuluh untuk mengurangi sumber inokulum.
Konsultasikan pengendalian: Pastikan diagnosis dan penggunaan pestisida dikonsultasikan dengan penyuluh pertanian setempat.',
    ''
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM disease_catalog WHERE LOWER(TRIM(disease_name)) = LOWER('Bercak Coklat')
);

INSERT INTO disease_catalog (disease_name, cause, prevention, recommendation, image_path)
SELECT
    'Tungro',
    'Virus tungro: Tungro disebabkan oleh virus yang ditularkan terutama oleh wereng hijau.
Tanaman inang: Tanaman padi yang terinfeksi dapat menjadi sumber virus bagi tanaman lain.',
    'Pilih varietas tahan: Gunakan varietas yang direkomendasikan untuk daerah setempat.
Tanam serempak: Ikuti jadwal tanam setempat dan pantau populasi wereng hijau.',
    'Gunakan varietas tahan, tanam serempak, cabut tanaman bergejala sesuai anjuran setempat, dan pantau keberadaan wereng hijau.
Pantau wereng hijau: Periksa tanaman dan keberadaan vektor secara rutin.
Minta arahan penyuluh: Konfirmasikan gejala dan tindakan pengendalian sebelum mengambil tindakan di lahan.',
    ''
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM disease_catalog WHERE LOWER(TRIM(disease_name)) = LOWER('Tungro')
);

INSERT INTO disease_catalog (disease_name, cause, prevention, recommendation, image_path)
SELECT
    'Hawar Daun',
    'Bakteri penyebab: Hawar daun bakteri disebabkan oleh Xanthomonas oryzae pv. oryzae.
Penyebaran: Bakteri dapat menyebar melalui air, sisa tanaman, dan luka pada tanaman, terutama pada kondisi yang mendukung.',
    'Gunakan varietas tahan: Pilih varietas sesuai rekomendasi penyuluh dan kondisi wilayah.
Jaga sanitasi dan pemupukan: Hindari nitrogen berlebihan dan kelola sisa tanaman terinfeksi dengan benar.',
    'Gunakan varietas tahan, hindari pemupukan nitrogen berlebihan, jaga sanitasi lahan, dan minta saran penyuluh untuk pengendalian.
Seleksi varietas dan perlakuan benih: Gunakan varietas yang direkomendasikan dan benih sehat; lakukan perlakuan benih hanya sesuai dosis anjuran serta hindari melukai bibit.
Pemupukan berimbang: Cukupi kebutuhan Kalium (K) dan Silika (Si), serta hindari Nitrogen (Urea) berlebihan.
Pengaturan jarak tanam: Jaga sirkulasi udara dan kurangi kelembapan di area pertanaman.
Sanitasi dan pengairan berselang: Kelola gulma dan sisa tanaman terinfeksi, jaga drainase, serta ikuti anjuran pengairan setempat.',
    ''
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM disease_catalog WHERE LOWER(TRIM(disease_name)) = LOWER('Hawar Daun')
);

INSERT INTO disease_catalog (disease_name, cause, prevention, recommendation, image_path)
SELECT
    'Hispa Padi',
    'Hama penyebab: Hispa padi adalah kumbang yang merusak jaringan daun pada fase dewasa maupun larva.
Gulma inang: Gulma di sekitar pertanaman dapat menjadi tempat berlindung hama.',
    'Pantau pertanaman: Periksa daun secara berkala untuk menemukan guratan putih atau kerusakan awal.
Kelola gulma: Jaga kebersihan pematang dan kendalikan gulma inang sesuai anjuran setempat.',
    'Nilai tingkat serangan: Pantau sebaran kerusakan dan jumlah hama sebelum memilih tindakan.
Ikuti rekomendasi lokal: Lakukan pengendalian sesuai ambang dan arahan penyuluh pertanian.',
    'local:disease-catalog/f78d867e09ce7d60811f6ad76029cc92.jpg'
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM disease_catalog WHERE LOWER(TRIM(disease_name)) = LOWER('Hispa Padi')
);
