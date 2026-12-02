<?php

declare(strict_types=1);

final class PopularityMonteCarlo
{
    public const ITERATIONS = 10000;
    public const BASELINE_WEIGHT = 0.5;
    public const MIN_WEIGHT = 0.25;
    public const MAX_WEIGHT = 0.75;
    public const TOP_K = 6;

    public static function loadCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('CSV sumber tidak dapat dibuka.');
        }

        try {
            $headers = fgetcsv($handle);
            if ($headers === false) {
                throw new RuntimeException('CSV sumber kosong.');
            }
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
            $required = ['destination_id', 'destination_name', 'avg_rating', 'paid_transactions'];
            if (array_diff($required, $headers) !== []) {
                throw new RuntimeException('CSV wajib memiliki kolom: ' . implode(', ', $required));
            }
            $positions = array_flip($headers);
            $destinations = [];
            $seenIds = [];

            while (($row = fgetcsv($handle)) !== false) {
                if ($row === [null]) {
                    continue;
                }
                $id = trim((string) ($row[$positions['destination_id']] ?? ''));
                $name = trim((string) ($row[$positions['destination_name']] ?? ''));
                $rating = trim((string) ($row[$positions['avg_rating']] ?? ''));
                $transactions = trim((string) ($row[$positions['paid_transactions']] ?? ''));

                if ($id === '' || $name === '' || !is_numeric($rating) || !is_numeric($transactions)) {
                    throw new RuntimeException('Ada baris CSV dengan ID, nama, rating, atau transaksi tidak valid.');
                }
                $ratingValue = (float) $rating;
                $transactionValue = (float) $transactions;
                if (!is_finite($ratingValue) || $ratingValue < 0 || !is_finite($transactionValue)
                    || $transactionValue < 0 || floor($transactionValue) !== $transactionValue) {
                    throw new RuntimeException('Rating harus finite dan nonnegatif; transaksi harus bilangan bulat nonnegatif.');
                }
                if (isset($seenIds[$id])) {
                    throw new RuntimeException('CSV memiliki destination_id duplikat: ' . $id);
                }

                $seenIds[$id] = true;
                $destinations[] = [
                    'destination_id' => $id,
                    'destination_name' => $name,
                    'avg_rating' => $ratingValue,
                    'paid_transactions' => (int) $transactionValue,
                ];
            }

            return self::validateDestinations($destinations);
        } finally {
            fclose($handle);
        }
    }

    public static function aggregateFromDatabase(): array
    {
        $destinations = \Illuminate\Support\Facades\DB::table('destinations')
            ->select('id', 'tujuan')
            ->orderBy('id')
            ->get();
        $ratings = \Illuminate\Support\Facades\DB::table('ulasan')
            ->select('destinations_id')
            ->selectRaw('AVG(rating) as avg_rating')
            ->groupBy('destinations_id')
            ->get()
            ->keyBy('destinations_id');
        $transactions = \Illuminate\Support\Facades\DB::table('transaksi')
            ->where('status', '=', 'paid')
            ->select('ID_Wisata')
            ->selectRaw('COUNT(DISTINCT ID_Transaksi) as paid_transactions')
            ->groupBy('ID_Wisata')
            ->get()
            ->keyBy('ID_Wisata');

        $rows = [];
        foreach ($destinations as $destination) {
            $rating = $ratings->get($destination->id);
            $transaction = $transactions->get($destination->id);
            $rows[] = [
                'destination_id' => (string) $destination->id,
                'destination_name' => (string) $destination->tujuan,
                'avg_rating' => $rating === null ? 0.0 : (float) $rating->avg_rating,
                'paid_transactions' => $transaction === null ? 0 : (int) $transaction->paid_transactions,
            ];
        }

        return self::validateDestinations($rows);
    }

    public static function rank(array $destinations, float $weight): array
    {
        $ranked = [];
        foreach ($destinations as $destination) {
            $destination['score'] = $destination['avg_rating'] + ($weight * $destination['paid_transactions']);
            $ranked[] = $destination;
        }

        usort($ranked, static function (array $left, array $right): int {
            $scoreOrder = $right['score'] <=> $left['score'];
            return $scoreOrder !== 0 ? $scoreOrder : ((float) $left['destination_id'] <=> (float) $right['destination_id']);
        });

        foreach ($ranked as $index => &$destination) {
            $destination['rank'] = $index + 1;
        }
        unset($destination);

        return $ranked;
    }

    public static function simulate(array $destinations, int $iterations, int $seed, ?callable $onIteration = null): array
    {
        $destinations = self::validateDestinations($destinations);
        if ($destinations === [] || $iterations < 1 || $seed < 0) {
            throw new InvalidArgumentException('Diperlukan destinasi, iterasi positif, dan seed nonnegatif.');
        }

        $baseline = self::rank($destinations, self::BASELINE_WEIGHT);
        $summary = [];
        foreach ($destinations as $destination) {
            $id = (string) $destination['destination_id'];
            $summary[$id] = $destination + [
                'top6_count' => 0,
                'rank_sum' => 0,
                'rank_positions' => array_fill(1, count($destinations), 0),
            ];
        }

        mt_srand($seed, MT_RAND_MT19937);
        for ($iteration = 1; $iteration <= $iterations; $iteration++) {
            $weight = self::MIN_WEIGHT + (mt_rand() / mt_getrandmax()) * (self::MAX_WEIGHT - self::MIN_WEIGHT);
            $ranked = self::rank($destinations, $weight);

            foreach ($ranked as $destination) {
                $id = (string) $destination['destination_id'];
                $rank = $destination['rank'];
                $summary[$id]['rank_sum'] += $rank;
                $summary[$id]['rank_positions'][$rank]++;
                if ($rank <= self::TOP_K) {
                    $summary[$id]['top6_count']++;
                }
            }

            if ($onIteration !== null) {
                $onIteration($iteration, $weight, $ranked);
            }
        }

        foreach ($summary as &$item) {
            $item['top6_percent'] = ($item['top6_count'] / $iterations) * 100;
            $item['outside_top6_count'] = $iterations - $item['top6_count'];
            $item['average_rank'] = $item['rank_sum'] / $iterations;
            $item['average_top6_rank'] = $item['top6_count'] === 0
                ? null
                : self::top6RankSum($item['rank_positions']) / $item['top6_count'];
            $item['min_top6_rank'] = self::extremeObservedRank($item['rank_positions'], true);
            $item['max_top6_rank'] = self::extremeObservedRank($item['rank_positions'], false);
            $item['distinct_top6_positions'] = count(array_filter(
                array_slice($item['rank_positions'], 0, self::TOP_K, true),
                static fn (int $count): bool => $count > 0
            ));
        }
        unset($item);

        return [
            'baseline' => $baseline,
            'summary' => array_values($summary),
            'iterations' => $iterations,
            'seed' => $seed,
        ];
    }

    private static function validateDestinations(array $destinations): array
    {
        $validated = [];
        $seenIds = [];
        foreach ($destinations as $destination) {
            foreach (['destination_id', 'destination_name', 'avg_rating', 'paid_transactions'] as $key) {
                if (!array_key_exists($key, $destination)) {
                    throw new InvalidArgumentException('Data sumber tidak memiliki kolom ' . $key . '.');
                }
            }
            $id = (string) $destination['destination_id'];
            $rating = (float) $destination['avg_rating'];
            $transactions = (float) $destination['paid_transactions'];
            if ($id === '' || trim((string) $destination['destination_name']) === '' || !is_finite($rating)
                || $rating < 0 || !is_finite($transactions) || $transactions < 0 || floor($transactions) !== $transactions) {
                throw new InvalidArgumentException('Data agregat berisi nilai yang tidak valid.');
            }
            if (isset($seenIds[$id])) {
                throw new InvalidArgumentException('Data agregat memiliki destination_id duplikat: ' . $id);
            }

            $seenIds[$id] = true;
            $validated[] = [
                'destination_id' => $id,
                'destination_name' => trim((string) $destination['destination_name']),
                'avg_rating' => $rating,
                'paid_transactions' => (int) $transactions,
            ];
        }

        return $validated;
    }

    private static function top6RankSum(array $rankPositions): int
    {
        $sum = 0;
        foreach (array_slice($rankPositions, 0, self::TOP_K, true) as $rank => $count) {
            $sum += $rank * $count;
        }

        return $sum;
    }

    private static function extremeObservedRank(array $rankPositions, bool $minimum): ?int
    {
        $positions = array_keys(array_filter(
            array_slice($rankPositions, 0, self::TOP_K, true),
            static fn (int $count): bool => $count > 0
        ));
        if ($positions === []) {
            return null;
        }

        return $minimum ? min($positions) : max($positions);
    }
}

function monteCarloWriteCsvRow($handle, array $row): void
{
    fputcsv($handle, $row);
}

function monteCarloEscape(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function monteCarloWriteCharts(string $directory, array $result): void
{
    $summary = $result['summary'];
    $iterations = $result['iterations'];
    $frequencyRows = $summary;
    usort($frequencyRows, static fn (array $a, array $b): int =>
        ($b['top6_count'] <=> $a['top6_count']) ?: ((float) $a['destination_id'] <=> (float) $b['destination_id'])
    );

    $rowHeight = 30;
    $height = 70 + count($frequencyRows) * $rowHeight;
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="960" height="' . $height . '" viewBox="0 0 960 ' . $height . '">';
    $svg .= '<rect width="100%" height="100%" fill="#fbfcfa"/><text x="24" y="32" font-size="20" font-family="Arial" fill="#172b2a">Frekuensi destinasi masuk Top-6</text>';
    foreach ($frequencyRows as $index => $item) {
        $y = 58 + ($index * $rowHeight);
        $barWidth = 540 * ($item['top6_percent'] / 100);
        $svg .= '<text x="24" y="' . ($y + 16) . '" font-size="12" font-family="Arial" fill="#263b3a">' . monteCarloEscape($item['destination_name']) . '</text>';
        $svg .= '<rect x="300" y="' . $y . '" width="540" height="18" fill="#e6ece9" rx="2"/>';
        $svg .= '<rect x="300" y="' . $y . '" width="' . number_format($barWidth, 2, '.', '') . '" height="18" fill="#147d74" rx="2"/>';
        $svg .= '<text x="850" y="' . ($y + 14) . '" font-size="12" font-family="Arial" fill="#263b3a">' . number_format($item['top6_percent'], 1) . '%</text>';
    }
    file_put_contents($directory . DIRECTORY_SEPARATOR . 'top6_frequency.svg', $svg . '</svg>');

    $columns = ['1', '2', '3', '4', '5', '6', '7+'];
    $heatHeight = 70 + count($summary) * 34;
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="1040" height="' . $heatHeight . '" viewBox="0 0 1040 ' . $heatHeight . '">';
    $svg .= '<rect width="100%" height="100%" fill="#fbfcfa"/><text x="24" y="30" font-size="20" font-family="Arial" fill="#172b2a">Distribusi posisi ranking per destinasi</text>';
    foreach ($columns as $columnIndex => $column) {
        $x = 390 + ($columnIndex * 86);
        $svg .= '<text x="' . $x . '" y="56" font-size="12" font-family="Arial" fill="#263b3a">Rank ' . $column . '</text>';
    }
    foreach ($summary as $index => $item) {
        $y = 65 + ($index * 34);
        $svg .= '<text x="24" y="' . ($y + 17) . '" font-size="12" font-family="Arial" fill="#263b3a">' . monteCarloEscape($item['destination_name']) . '</text>';
        for ($columnIndex = 0; $columnIndex < 7; $columnIndex++) {
            if ($columnIndex < PopularityMonteCarlo::TOP_K) {
                $count = $item['rank_positions'][$columnIndex + 1];
            } else {
                $count = array_sum(array_slice($item['rank_positions'], PopularityMonteCarlo::TOP_K, null, true));
            }
            $percent = ($count / $iterations) * 100;
            $shade = (int) round(245 - (min($percent, 100) / 100 * 100));
            $fill = sprintf('#%02x%02x%02x', $shade, min(220, $shade + 20), min(190, $shade + 4));
            $x = 380 + ($columnIndex * 86);
            $svg .= '<rect x="' . $x . '" y="' . $y . '" width="78" height="24" fill="' . $fill . '" stroke="#d7e1dc"/>';
            $svg .= '<text x="' . ($x + 5) . '" y="' . ($y + 16) . '" font-size="11" font-family="Arial" fill="#172b2a">' . number_format($percent, 1) . '%</text>';
        }
    }
    file_put_contents($directory . DIRECTORY_SEPARATOR . 'rank_distribution.svg', $svg . '</svg>');

    $baselineById = [];
    foreach ($result['baseline'] as $item) {
        $baselineById[$item['destination_id']] = $item['rank'];
    }
    $count = count($summary);
    $comparisonHeight = 80 + $count * 42;
    $plotStart = 350;
    $plotWidth = 550;
    $maxRank = max(1, $count);
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="960" height="' . $comparisonHeight . '" viewBox="0 0 960 ' . $comparisonHeight . '">';
    $svg .= '<rect width="100%" height="100%" fill="#fbfcfa"/><text x="24" y="30" font-size="20" font-family="Arial" fill="#172b2a">Baseline (w=0.5) vs rata-rata rank simulasi</text>';
    $svg .= '<circle cx="30" cy="52" r="5" fill="#cf5b43"/><text x="42" y="56" font-size="12" font-family="Arial" fill="#263b3a">Baseline</text><circle cx="125" cy="52" r="5" fill="#147d74"/><text x="137" y="56" font-size="12" font-family="Arial" fill="#263b3a">Rata-rata simulasi</text>';
    foreach ($summary as $index => $item) {
        $y = 72 + ($index * 42);
        $baseRank = $baselineById[$item['destination_id']] ?? null;
        $baseX = $baseRank === null ? null : $plotStart + (($baseRank - 1) / $maxRank) * $plotWidth;
        $meanX = $plotStart + (($item['average_rank'] - 1) / $maxRank) * $plotWidth;
        $svg .= '<text x="24" y="' . ($y + 5) . '" font-size="12" font-family="Arial" fill="#263b3a">' . monteCarloEscape($item['destination_name']) . '</text>';
        if ($baseX !== null) {
            $svg .= '<line x1="' . number_format($baseX, 2, '.', '') . '" y1="' . $y . '" x2="' . number_format($meanX, 2, '.', '') . '" y2="' . $y . '" stroke="#aebbb6" stroke-width="2"/>';
            $svg .= '<circle cx="' . number_format($baseX, 2, '.', '') . '" cy="' . $y . '" r="5" fill="#cf5b43"/>';
        }
        $svg .= '<circle cx="' . number_format($meanX, 2, '.', '') . '" cy="' . $y . '" r="5" fill="#147d74"/>';
    }
    file_put_contents($directory . DIRECTORY_SEPARATOR . 'baseline_vs_simulation.svg', $svg . '</svg>');
}

function monteCarloWriteReport(string $directory, array $result, string $source, string $sourceHash): void
{
    $summary = $result['summary'];
    usort($summary, static fn (array $a, array $b): int =>
        ($b['top6_count'] <=> $a['top6_count']) ?: ($a['average_rank'] <=> $b['average_rank'])
    );
    $baseline = array_slice($result['baseline'], 0, PopularityMonteCarlo::TOP_K);
    $baselineIds = array_column($baseline, 'destination_id');
    $simulatedTop6 = array_column(array_filter($summary, static fn (array $item): bool => $item['top6_count'] > 0), 'destination_id');
    $baselineOnly = array_values(array_diff($baselineIds, $simulatedTop6));
    $simulationOnly = array_values(array_diff($simulatedTop6, $baselineIds));
    $stable = array_values(array_filter($summary, static fn (array $item): bool => $item['top6_count'] === $result['iterations']));
    $variable = array_values(array_filter($summary, static fn (array $item): bool => $item['distinct_top6_positions'] > 1));

    $markdown = "# Monte Carlo Sensitivitas Popularitas Homepage\n\n";
    $markdown .= "Sumber data: {$source}. Snapshot SHA-256: `{$sourceHash}`.\n\n";
    $markdown .= "- Iterasi: {$result['iterations']}\n- Seed MT19937: {$result['seed']}\n- Distribusi bobot: Uniform [0.25, 0.75]\n- Baseline: w = 0.5\n- Destinasi dianalisis: " . count($result['summary']) . "\n\n";
    $markdown .= "Skor dihitung sebagai `AVG(rating) + (w × jumlah transaksi paid)`. Rating dan transaksi diagregasi terpisah per destinasi; transaksi menghitung `COUNT(DISTINCT ID_Transaksi)` hanya dengan status `paid`, bukan jumlah tiket. Dataset ini menggambarkan data aktual pada saat ekspor/query, bukan populasi hipotetis yang diacak.\n\n";
    $markdown .= "Rentang Uniform 0.25–0.75 adalah skenario sensitivitas eksploratif sebesar ±50% dari koefisien baseline. Rentang tersebut bukan interval kepercayaan, hasil estimasi statistik, atau distribusi probabilitas empiris untuk bobot transaksi.\n\n";
    $markdown .= "## Baseline Top-6\n\n| Rank | ID | Destinasi | Rata-rata rating | Transaksi paid | Skor baseline |\n|---:|---:|---|---:|---:|---:|\n";
    foreach ($baseline as $item) {
        $markdown .= '| ' . $item['rank'] . ' | ' . $item['destination_id'] . ' | ' . str_replace('|', '\\|', $item['destination_name']) . ' | ' . number_format($item['avg_rating'], 4) . ' | ' . $item['paid_transactions'] . ' | ' . number_format($item['score'], 4) . " |\n";
    }

    $markdown .= "\n## Frekuensi dan Ranking\n\nSemua destinasi diranking pada setiap iterasi, bukan hanya Top-6. `Rata-rata rank` adalah rata-rata atas seluruh posisi (1 sampai jumlah destinasi), sehingga destinasi di luar Top-6 tetap tercermin dan tidak dihapus atau diganti rank 7. `Rata-rata rank saat Top-6` dihitung hanya pada iterasi ketika destinasi masuk Top-6; frekuensi dan jumlah iterasi di luar Top-6 dilaporkan terpisah.\n\n";
    $markdown .= "| ID | Destinasi | Top-6 (kali) | Top-6 (%) | Di luar Top-6 (kali) | Rata-rata rank semua iterasi | Rata-rata rank saat Top-6 | Posisi Top-6 teramati |\n|---:|---|---:|---:|---:|---:|---:|---|\n";
    foreach ($summary as $item) {
        $positions = [];
        foreach (array_slice($item['rank_positions'], 0, PopularityMonteCarlo::TOP_K, true) as $rank => $count) {
            if ($count > 0) {
                $positions[] = $rank;
            }
        }
        $averageTop6 = $item['average_top6_rank'] === null ? 'Tidak pernah masuk' : number_format($item['average_top6_rank'], 3);
        $markdown .= '| ' . $item['destination_id'] . ' | ' . str_replace('|', '\\|', $item['destination_name']) . ' | ' . $item['top6_count'] . ' | ' . number_format($item['top6_percent'], 2) . '% | ' . $item['outside_top6_count'] . ' | ' . number_format($item['average_rank'], 3) . ' | ' . $averageTop6 . ' | ' . ($positions === [] ? '-' : implode(', ', $positions)) . " |\n";
    }

    $compositionChanged = $baselineOnly !== [] || $simulationOnly !== [];
    $markdown .= "\n## Stabilitas dan Perbandingan\n\n";
    $markdown .= '- Komposisi baseline Top-6 berubah pada setidaknya sebagian bobot: ' . ($compositionChanged ? 'ya' : 'tidak') . ".\n";
    $markdown .= '- Anggota baseline yang tidak pernah masuk Top-6 pada simulasi: ' . ($baselineOnly === [] ? 'tidak ada' : implode(', ', $baselineOnly)) . ".\n";
    $markdown .= '- Destinasi di luar baseline yang pernah masuk Top-6: ' . ($simulationOnly === [] ? 'tidak ada' : implode(', ', $simulationOnly)) . ".\n";
    $markdown .= '- Destinasi yang selalu berada di Top-6 (frekuensi 100%): ' . ($stable === [] ? 'tidak ada' : implode(', ', array_column($stable, 'destination_name'))) . ".\n";
    $markdown .= '- Destinasi yang menempati lebih dari satu posisi berbeda saat berada di Top-6: ' . ($variable === [] ? 'tidak ada' : implode(', ', array_column($variable, 'destination_name'))) . ".\n\n";
    $markdown .= "Kesimpulan dibatasi pada sensitivitas dan kestabilan urutan popularitas homepage terhadap koefisien transaksi. Simulasi ini tidak mengukur akurasi chatbot, relevansi terhadap preferensi pengguna, kualitas IBCF, maupun akurasi/relevansi rekomendasi secara umum.\n";
    file_put_contents($directory . DIRECTORY_SEPARATOR . 'summary.md', $markdown);

    $table = "| Rank baseline | Destinasi | Skor baseline | Top-6 simulasi (kali) | Top-6 simulasi (%) | Rata-rata rank semua iterasi |\n|---:|---|---:|---:|---:|---:|\n";
    $summaryById = [];
    foreach ($summary as $item) {
        $summaryById[$item['destination_id']] = $item;
    }
    foreach ($baseline as $item) {
        $aggregate = $summaryById[$item['destination_id']];
        $table .= '| ' . $item['rank'] . ' | ' . str_replace('|', '\\|', $item['destination_name']) . ' | ' . number_format($item['score'], 4) . ' | ' . $aggregate['top6_count'] . ' | ' . number_format($aggregate['top6_percent'], 2) . '% | ' . number_format($aggregate['average_rank'], 3) . " |\n";
    }
    file_put_contents($directory . DIRECTORY_SEPARATOR . 'report_ready_table.md', $table);
}

function monteCarloBootstrapLaravel(string $root): void
{
    require_once $root . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
    $environmentFile = file_exists($root . DIRECTORY_SEPARATOR . '.env') ? '.env' : (file_exists($root . DIRECTORY_SEPARATOR . 'env') ? 'env' : null);
    if ($environmentFile !== null) {
        \Dotenv\Dotenv::createImmutable($root, $environmentFile)->safeLoad();
    }
    $app = require $root . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'app.php';
    if ($environmentFile !== null) {
        $app->loadEnvironmentFrom($environmentFile);
    }
    $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
}

function monteCarloRun(array $arguments): void
{
    $options = [];
    foreach (array_slice($arguments, 1) as $argument) {
        if (!str_starts_with($argument, '--') || !str_contains($argument, '=')) {
            throw new InvalidArgumentException('Gunakan opsi --seed=N, --input=FILE, atau --output-dir=DIR.');
        }
        [$key, $value] = explode('=', substr($argument, 2), 2);
        $options[$key] = $value;
    }
    $unknown = array_diff(array_keys($options), ['seed', 'input', 'output-dir']);
    if ($unknown !== []) {
        throw new InvalidArgumentException('Opsi tidak dikenal: ' . implode(', ', $unknown));
    }

    $seed = isset($options['seed']) && ctype_digit($options['seed']) ? (int) $options['seed'] : (isset($options['seed']) ? -1 : 20261106);
    if ($seed < 0) {
        throw new InvalidArgumentException('Seed harus bilangan bulat nonnegatif.');
    }
    $root = dirname(__DIR__);
    $directory = $options['output-dir'] ?? ($root . DIRECTORY_SEPARATOR . 'analysis' . DIRECTORY_SEPARATOR . 'monte-carlo-popularity');
    if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
        throw new RuntimeException('Direktori output tidak dapat dibuat.');
    }

    if (isset($options['input'])) {
        $sourcePath = $options['input'];
        $destinations = PopularityMonteCarlo::loadCsv($sourcePath);
        $source = 'CSV aktual (' . basename($sourcePath) . ')';
    } else {
        monteCarloBootstrapLaravel($root);
        try {
            \Illuminate\Support\Facades\DB::connection()->getPdo();
            $destinations = PopularityMonteCarlo::aggregateFromDatabase();
        } catch (Throwable $exception) {
            throw new RuntimeException('Database tidak dapat diakses atau agregasi gagal. Ekspor data aktual ke CSV sesuai template dan jalankan ulang dengan --input=FILE. Tidak ada data simulasi yang dibuat.');
        }
        $source = 'database Laravel (query baca-saja)';
    }
    if ($destinations === []) {
        throw new RuntimeException('Sumber data tidak berisi destinasi; tidak ada output simulasi yang dibuat.');
    }

    $sourceCsv = fopen($directory . DIRECTORY_SEPARATOR . 'source_data.csv', 'wb');
    $iterationCsv = fopen($directory . DIRECTORY_SEPARATOR . 'iterations.csv', 'wb');
    $summaryCsv = fopen($directory . DIRECTORY_SEPARATOR . 'top6_frequency_and_ranking.csv', 'wb');
    $baselineCsv = fopen($directory . DIRECTORY_SEPARATOR . 'baseline_ranking.csv', 'wb');
    foreach ([$sourceCsv, $iterationCsv, $summaryCsv, $baselineCsv] as $handle) {
        if ($handle === false) {
            throw new RuntimeException('File output CSV tidak dapat dibuat.');
        }
    }

    monteCarloWriteCsvRow($sourceCsv, ['destination_id', 'destination_name', 'avg_rating', 'paid_transactions']);
    foreach ($destinations as $destination) {
        monteCarloWriteCsvRow($sourceCsv, array_values($destination));
    }
    fclose($sourceCsv);
    $sourceHash = hash_file('sha256', $directory . DIRECTORY_SEPARATOR . 'source_data.csv');

    monteCarloWriteCsvRow($iterationCsv, ['iteration', 'weight', 'destination_id', 'destination_name', 'avg_rating', 'paid_transactions', 'score', 'rank', 'in_top_6']);
    $result = PopularityMonteCarlo::simulate(
        $destinations,
        PopularityMonteCarlo::ITERATIONS,
        $seed,
        static function (int $iteration, float $weight, array $ranked) use ($iterationCsv): void {
            foreach ($ranked as $destination) {
                monteCarloWriteCsvRow($iterationCsv, [
                    $iteration,
                    number_format($weight, 12, '.', ''),
                    $destination['destination_id'],
                    $destination['destination_name'],
                    number_format($destination['avg_rating'], 6, '.', ''),
                    $destination['paid_transactions'],
                    number_format($destination['score'], 12, '.', ''),
                    $destination['rank'],
                    $destination['rank'] <= PopularityMonteCarlo::TOP_K ? 1 : 0,
                ]);
            }
        }
    );
    fclose($iterationCsv);

    monteCarloWriteCsvRow($baselineCsv, ['rank', 'destination_id', 'destination_name', 'avg_rating', 'paid_transactions', 'score']);
    foreach (array_slice($result['baseline'], 0, PopularityMonteCarlo::TOP_K) as $item) {
        monteCarloWriteCsvRow($baselineCsv, [$item['rank'], $item['destination_id'], $item['destination_name'], $item['avg_rating'], $item['paid_transactions'], $item['score']]);
    }
    fclose($baselineCsv);

    $summary = $result['summary'];
    usort($summary, static fn (array $a, array $b): int =>
        ($b['top6_count'] <=> $a['top6_count']) ?: ($a['average_rank'] <=> $b['average_rank'])
    );
    monteCarloWriteCsvRow($summaryCsv, [
        'destination_id', 'destination_name', 'top6_count', 'top6_percent', 'outside_top6_count',
        'average_rank_all_iterations', 'average_rank_when_top6', 'min_top6_rank', 'max_top6_rank',
        'distinct_top6_positions', 'rank_1_count', 'rank_2_count', 'rank_3_count', 'rank_4_count',
        'rank_5_count', 'rank_6_count', 'rank_7_plus_count',
    ]);
    foreach ($summary as $item) {
        $rankCounts = array_slice($item['rank_positions'], 0, PopularityMonteCarlo::TOP_K, true);
        $outsideCount = array_sum(array_slice($item['rank_positions'], PopularityMonteCarlo::TOP_K, null, true));
        monteCarloWriteCsvRow($summaryCsv, [
            $item['destination_id'], $item['destination_name'], $item['top6_count'], number_format($item['top6_percent'], 6, '.', ''),
            $item['outside_top6_count'], number_format($item['average_rank'], 6, '.', ''),
            $item['average_top6_rank'] === null ? '' : number_format($item['average_top6_rank'], 6, '.', ''),
            $item['min_top6_rank'] ?? '', $item['max_top6_rank'] ?? '', $item['distinct_top6_positions'],
            ...array_values($rankCounts), $outsideCount,
        ]);
    }
    fclose($summaryCsv);

    $result['summary'] = $summary;
    monteCarloWriteCharts($directory, $result);
    monteCarloWriteReport($directory, $result, $source, $sourceHash);
    echo 'Monte Carlo selesai: ' . $result['iterations'] . ' iterasi, ' . count($destinations) . ' destinasi, seed ' . $seed . PHP_EOL;
    echo 'Sumber: ' . $source . PHP_EOL;
    echo 'Output: ' . $directory . PHP_EOL;
}

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    try {
        monteCarloRun($argv);
    } catch (Throwable $exception) {
        fwrite(STDERR, 'Gagal: ' . $exception->getMessage() . PHP_EOL);
        exit(1);
    }
}