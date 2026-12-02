# Monte Carlo Sensitivitas Popularitas Homepage

Sumber data: database Laravel (query baca-saja). Snapshot SHA-256: `ce93abdb5cabed48574bc72f1c3707b0d85375eaff96bf23ae907705e1f896fa`.

- Iterasi: 10000
- Seed MT19937: 20261106
- Distribusi bobot: Uniform [0.25, 0.75]
- Baseline: w = 0.5
- Destinasi dianalisis: 47

Skor dihitung sebagai `AVG(rating) + (w × jumlah transaksi paid)`. Rating dan transaksi diagregasi terpisah per destinasi; transaksi menghitung `COUNT(DISTINCT ID_Transaksi)` hanya dengan status `paid`, bukan jumlah tiket. Dataset ini menggambarkan data aktual pada saat ekspor/query, bukan populasi hipotetis yang diacak.

Rentang Uniform 0.25–0.75 adalah skenario sensitivitas eksploratif sebesar ±50% dari koefisien baseline. Rentang tersebut bukan interval kepercayaan, hasil estimasi statistik, atau distribusi probabilitas empiris untuk bobot transaksi.

## Baseline Top-6

| Rank | ID | Destinasi | Rata-rata rating | Transaksi paid | Skor baseline |
|---:|---:|---|---:|---:|---:|
| 1 | 50 | One Batam Mall | 4.0000 | 3 | 5.5000 |
| 2 | 38 | Pemko Batam | 4.0000 | 0 | 4.0000 |
| 3 | 39 | Fery Terminal Batam Center | 2.9375 | 0 | 2.9375 |
| 4 | 41 | Pantai Vio Vio | 2.7857 | 0 | 2.7857 |
| 5 | 40 | Taman Rusa Sekupang | 2.5000 | 0 | 2.5000 |
| 6 | 42 | Timezone Mega Mall | 0.0000 | 1 | 0.5000 |

## Frekuensi dan Ranking

Semua destinasi diranking pada setiap iterasi, bukan hanya Top-6. `Rata-rata rank` adalah rata-rata atas seluruh posisi (1 sampai jumlah destinasi), sehingga destinasi di luar Top-6 tetap tercermin dan tidak dihapus atau diganti rank 7. `Rata-rata rank saat Top-6` dihitung hanya pada iterasi ketika destinasi masuk Top-6; frekuensi dan jumlah iterasi di luar Top-6 dilaporkan terpisah.

| ID | Destinasi | Top-6 (kali) | Top-6 (%) | Di luar Top-6 (kali) | Rata-rata rank semua iterasi | Rata-rata rank saat Top-6 | Posisi Top-6 teramati |
|---:|---|---:|---:|---:|---:|---:|---|
| 50 | One Batam Mall | 10000 | 100.00% | 0 | 1.000 | 1.000 | 1 |
| 38 | Pemko Batam | 10000 | 100.00% | 0 | 2.000 | 2.000 | 2 |
| 39 | Fery Terminal Batam Center | 10000 | 100.00% | 0 | 3.000 | 3.000 | 3 |
| 41 | Pantai Vio Vio | 10000 | 100.00% | 0 | 4.000 | 4.000 | 4 |
| 40 | Taman Rusa Sekupang | 10000 | 100.00% | 0 | 5.000 | 5.000 | 5 |
| 42 | Timezone Mega Mall | 10000 | 100.00% | 0 | 6.000 | 6.000 | 6 |
| 43 | Bioskop XXI Mega Mall | 0 | 0.00% | 10000 | 7.000 | Tidak pernah masuk | - |
| 44 | Pelabuhan Ferry International Harbour Bay | 0 | 0.00% | 10000 | 8.000 | Tidak pernah masuk | - |
| 45 | Jembatan Narasinga | 0 | 0.00% | 10000 | 9.000 | Tidak pernah masuk | - |
| 47 | Harmoni One | 0 | 0.00% | 10000 | 10.000 | Tidak pernah masuk | - |
| 48 | Batam View Hotel | 0 | 0.00% | 10000 | 11.000 | Tidak pernah masuk | - |
| 51 | Grand Batam Mall | 0 | 0.00% | 10000 | 12.000 | Tidak pernah masuk | - |
| 52 | Masjid Cheng Ho | 0 | 0.00% | 10000 | 13.000 | Tidak pernah masuk | - |
| 53 | Masjid Jabal Arafah | 0 | 0.00% | 10000 | 14.000 | Tidak pernah masuk | - |
| 54 | Pantai Elyora | 0 | 0.00% | 10000 | 15.000 | Tidak pernah masuk | - |
| 55 | Pantai Bale - Bale | 0 | 0.00% | 10000 | 16.000 | Tidak pernah masuk | - |
| 56 | Batam Hills Restaurant | 0 | 0.00% | 10000 | 17.000 | Tidak pernah masuk | - |
| 57 | Kelong Restaurant Citra Utama 188 | 0 | 0.00% | 10000 | 18.000 | Tidak pernah masuk | - |
| 58 | Makam Raja Nong Isa | 0 | 0.00% | 10000 | 19.000 | Tidak pernah masuk | - |
| 59 | Bandara Hang Nadim | 0 | 0.00% | 10000 | 20.000 | Tidak pernah masuk | - |
| 60 | Pelabuhan Ferry Internasional Teluk Senimba | 0 | 0.00% | 10000 | 21.000 | Tidak pernah masuk | - |
| 61 | Pelabuhan Domestik Sekupang | 0 | 0.00% | 10000 | 22.000 | Tidak pernah masuk | - |
| 62 | Pelabuhan Nongsapura | 0 | 0.00% | 10000 | 23.000 | Tidak pernah masuk | - |
| 63 | Museum Raja Ali Haji | 0 | 0.00% | 10000 | 24.000 | Tidak pernah masuk | - |
| 64 | Pelabuhan Punggur | 0 | 0.00% | 10000 | 25.000 | Tidak pernah masuk | - |
| 65 | RM Sederhana masakan padang - batu aji | 0 | 0.00% | 10000 | 26.000 | Tidak pernah masuk | - |
| 66 | Coffee Town Bakery | 0 | 0.00% | 10000 | 27.000 | Tidak pernah masuk | - |
| 67 | Modern Grill greenland | 0 | 0.00% | 10000 | 28.000 | Tidak pernah masuk | - |
| 68 | Vihara tua pek kong (Budhi Bhakti) | 0 | 0.00% | 10000 | 29.000 | Tidak pernah masuk | - |
| 70 | JomTea Batu Aji | 0 | 0.00% | 10000 | 30.000 | Tidak pernah masuk | - |
| 71 | Bidjeh Kopi | 0 | 0.00% | 10000 | 31.000 | Tidak pernah masuk | - |
| 72 | Spa Central Batam | 0 | 0.00% | 10000 | 32.000 | Tidak pernah masuk | - |
| 73 | Labatu Spa Batam | 0 | 0.00% | 10000 | 33.000 | Tidak pernah masuk | - |
| 74 | Martha Tilaar Salon | 0 | 0.00% | 10000 | 34.000 | Tidak pernah masuk | - |
| 78 | Puncak Beliung | 0 | 0.00% | 10000 | 35.000 | Tidak pernah masuk | - |
| 79 | Vitka Fitness | 0 | 0.00% | 10000 | 36.000 | Tidak pernah masuk | - |
| 80 | Bisa Fitness | 0 | 0.00% | 10000 | 37.000 | Tidak pernah masuk | - |
| 81 | Ex Camp Vietnam | 0 | 0.00% | 10000 | 38.000 | Tidak pernah masuk | - |
| 84 | Gedung Lembaga Adat Melayu | 0 | 0.00% | 10000 | 39.000 | Tidak pernah masuk | - |
| 85 | Rumah Melayu Limas Potong | 0 | 0.00% | 10000 | 40.000 | Tidak pernah masuk | - |
| 91 | Immaculate Conception Mary Church, pulau Galang | 0 | 0.00% | 10000 | 41.000 | Tidak pernah masuk | - |
| 93 | Ayam bakar De Peri | 0 | 0.00% | 10000 | 42.000 | Tidak pernah masuk | - |
| 96 | Dino's Gate | 0 | 0.00% | 10000 | 43.000 | Tidak pernah masuk | - |
| 97 | Gereja GPIB Jemaat Immanuel | 0 | 0.00% | 10000 | 44.000 | Tidak pernah masuk | - |
| 98 | Miniature House Indonesia | 0 | 0.00% | 10000 | 45.000 | Tidak pernah masuk | - |
| 99 | Makam Tumenggung Abdul Jamal | 0 | 0.00% | 10000 | 46.000 | Tidak pernah masuk | - |
| 103 | pantaii | 0 | 0.00% | 10000 | 47.000 | Tidak pernah masuk | - |

## Stabilitas dan Perbandingan

- Komposisi baseline Top-6 berubah pada setidaknya sebagian bobot: tidak.
- Anggota baseline yang tidak pernah masuk Top-6 pada simulasi: tidak ada.
- Destinasi di luar baseline yang pernah masuk Top-6: tidak ada.
- Destinasi yang selalu berada di Top-6 (frekuensi 100%): One Batam Mall, Pemko Batam, Fery Terminal Batam Center, Pantai Vio Vio, Taman Rusa Sekupang, Timezone Mega Mall.
- Destinasi yang menempati lebih dari satu posisi berbeda saat berada di Top-6: tidak ada.

Kesimpulan dibatasi pada sensitivitas dan kestabilan urutan popularitas homepage terhadap koefisien transaksi. Simulasi ini tidak mengukur akurasi chatbot, relevansi terhadap preferensi pengguna, kualitas IBCF, maupun akurasi/relevansi rekomendasi secara umum.
