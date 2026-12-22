<?php
// uygulama/rapor.php - Rapor sayfasının kategori / cins dağılımı

// Aynı ürünün farklı dolaplardaki kayıtlarını tek "çeşit" saymak için karşılaştırma anahtarı
function sadeAd($ad) {
    $harfler = ['ç'=>'c', 'ğ'=>'g', 'ı'=>'i', 'ö'=>'o', 'ş'=>'s', 'ü'=>'u', 'İ'=>'i', 'I'=>'i', 'Ç'=>'c', 'Ğ'=>'g', 'Ö'=>'o', 'Ş'=>'s', 'Ü'=>'u'];
    return preg_replace('/[^\p{L}\p{N}]/u', '', mb_strtolower(strtr((string)$ad, $harfler), 'UTF-8'));
}

// [toplam çeşit, [kategori => ['cesit', 'subs' => [cins => ['cesit', 'kayit', 'miktarlar' => [birim => toplam]]]]]]
// Kategoriler ve cinsler çeşit sayısına göre çoktan aza sıralıdır.
function kategoriDagilimi(array $urunler) {
    // Barkodsuz kayıt, aynı adlı barkodlu kayıtla aynı çeşit sayılır
    $addanBarkoda = [];
    foreach ($urunler as $u) {
        if (!empty($u['barcode'])) $addanBarkoda[sadeAd($u['name'])] = $u['barcode'];
    }

    $tumu = [];
    $dagilim = [];
    foreach ($urunler as $u) {
        $ad      = sadeAd($u['name']);
        $barkod  = !empty($u['barcode']) ? $u['barcode'] : ($addanBarkoda[$ad] ?? null);
        $anahtar = $barkod !== null ? "b_$barkod" : ($ad !== '' ? "n_$ad" : "id_{$u['id']}");
        $kat     = trim((string)$u['category']) ?: 'Diğer';
        $cins    = trim((string)$u['sub_category']) ?: (trim((string)$u['product_type']) ?: 'Genel');

        $tumu[$anahtar] = true;
        $dagilim[$kat]['cesitler'][$anahtar] = true;
        $c = &$dagilim[$kat]['subs'][$cins];
        $c['cesitler'][$anahtar] = true;
        $c['kayit'] = ($c['kayit'] ?? 0) + 1;
        $c['miktarlar'][$u['unit']] = ($c['miktarlar'][$u['unit']] ?? 0) + (float)$u['quantity'];
        unset($c);
    }

    $say = function(&$satir) { $satir['cesit'] = count($satir['cesitler']); unset($satir['cesitler']); };
    $sirala = function($a, $b) { return $b['cesit'] <=> $a['cesit']; };
    foreach ($dagilim as &$kategori) {
        $say($kategori);
        foreach ($kategori['subs'] as &$cins) { $say($cins); }
        unset($cins);
        uasort($kategori['subs'], $sirala);
    }
    unset($kategori);
    uasort($dagilim, $sirala);
    return [count($tumu), $dagilim];
}

// [Adet => 3, Kg => 1.5] -> "3 Adet + 1.5 Kg"
function miktarMetni(array $miktarlar) {
    return implode(' + ', array_map(function($b, $m) { return round($m, 2) . ' ' . $b; }, array_keys($miktarlar), $miktarlar));
}
