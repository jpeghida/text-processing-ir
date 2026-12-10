# Information Retrieval & Text Summarizer

Prototipe aplikasi web berbasis PHP dan MySQL/MariaDB untuk pemrosesan teks, pembobotan **TF-IDF**, pengukuran kemiripan dokumen menggunakan **Cosine Similarity**, serta peringkasan teks ekstraktif (**Extractive Text Summarization**).

## Fitur Utama
- **Pencarian & Peringkat Relevansi:** Menghitung kemiripan vektor antara kueri ($Q$) dan dokumen korpus ($D_1$–$D_8$) menggunakan *Cosine Similarity*.
- **Ringkasan Ekstraktif (40%):** Menyaring 40% alinea dengan skor bobot TF-IDF ($\sum W_{dt}$) tertinggi dan menyusunnya kembali sesuai urutan alinea.
- **Transparansi Matriks TF-IDF:** Menampilkan frekuensi kata (`TF`), `df`, `IDF = log10(N/df)`, dan bobot akhir (`Wdt`) per *term* lengkap dengan filter kata.
- **Manajemen Korpus Dinamis:** Menambah, menyunting, dan menghapus alinea dengan pembaruan tokenisasi dan bobot secara langsung di database.

## Cara Menjalankan di Lokal (Laragon / XAMPP)
1. Salin folder proyek ke direktori web server (`C:\laragon\www\text-processing-ir`).
2. Nyalakan layanan **Apache** dan **MySQL/MariaDB**.
3. Buat database `text_processing_ir` dan impor skrip tabel dari `database.sql` (atau sesuaikan kredensial di `config.php`).
4. Akses `http://localhost/text-processing-ir/` di browser.
