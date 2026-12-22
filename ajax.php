<?php
// ajax.php - Frontend ile Arka Plan Haberleşmesi
require 'db.php';

girisKontrol();
require_once __DIR__ . '/uygulama/konum.php';
require_once __DIR__ . '/uygulama/urun.php';

// Bundan sonra oturuma yazılmaz; kilidi bırakarak paralel AJAX isteklerinin birbirini beklemesini önle
session_write_close();

// JSON formatında yanıt vereceğimizi belirtelim
header('Content-Type: application/json; charset=utf-8');

// --- YARDIMCI FONKSİYON: TÜRKÇE SIRALAMA ---
function turkceSirala(&$array, $key = null) {
    if (class_exists('Collator')) {
        $collator = new Collator('tr_TR');
        if ($key) {
            usort($array, function($a, $b) use ($collator, $key) {
                return $collator->compare($a[$key], $b[$key]);
            });
        } else {
            $collator->sort($array);
        }
    } else {
        $sortFunc = function($a, $b) use ($key) {
            $valA = $key ? $a[$key] : $a;
            $valB = $key ? $b[$key] : $b;

            $tr_map = [
                'ç' => 'c1', 'Ç' => 'C1',
                'ğ' => 'g1', 'Ğ' => 'G1',
                'ı' => 'h1', 'I' => 'H1',
                'i' => 'h2', 'İ' => 'H2',
                'ö' => 'o1', 'Ö' => 'O1',
                'ş' => 's1', 'Ş' => 'S1',
                'ü' => 'u1', 'Ü' => 'U1'
            ];
            
            $transA = strtr(mb_strtolower($valA, 'UTF-8'), $tr_map);
            $transB = strtr(mb_strtolower($valB, 'UTF-8'), $tr_map);
            
            return strcmp($transA, $transB);
        };
        usort($array, $sortFunc);
    }
}

$islem = $_GET['islem'] ?? '';
$id    = $_GET['id'] ?? '';

try {
    // ── ÜRÜN TİPİ ENDPOINTLERİ ─────────────────────────────────────────────

    // PT-1: Kategoriye göre mevcut ürün tiplerini listele (dropdown/datalist için)
    if ($islem === 'product_types_listele') {
        $kategori   = trim($_GET['kategori'] ?? '');
        $altKategori = trim($_GET['alt_kategori'] ?? '');
        $params = [];
        $sql = "SELECT id, name, default_unit, min_threshold FROM product_types WHERE 1=1";
        if ($kategori !== '') { $sql .= " AND category = ?";     $params[] = $kategori; }
        if ($altKategori !== '') { $sql .= " AND sub_category = ?"; $params[] = $altKategori; }
        $sql .= " ORDER BY name ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode($results);
        exit;
    }

    // PT-2: Yeni ürün tipi kaydet veya var olanı getir
    if ($islem === 'product_type_kaydet' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        csrfKontrol($_POST['csrf_token'] ?? '');
        $name        = trim($_POST['name'] ?? '');
        $category    = trim($_POST['category'] ?? '');
        $subCategory = trim($_POST['sub_category'] ?? '');
        $unit        = birimDogrula($_POST['default_unit'] ?? 'Adet');
        $threshold   = (float)($_POST['min_threshold'] ?? 1.00);

        if (empty($name) || empty($category)) {
            echo json_encode(['hata' => 'Ürün tipi adı ve kategori zorunludur.']);
            exit;
        }

        // Aynı isimde varsa getir, yoksa oluştur
        $stmtChk = $pdo->prepare("SELECT id, name, default_unit, min_threshold FROM product_types WHERE name = ? AND category = ? AND sub_category = ?");
        $stmtChk->execute([$name, $category, $subCategory]);
        $mevcut = $stmtChk->fetch(PDO::FETCH_ASSOC);

        if ($mevcut) {
            echo json_encode(['ok' => true, 'yeni' => false, 'tip' => $mevcut]);
        } else {
            echo json_encode(['ok' => true, 'yeni' => true, 'tip' => urunTipiOlustur($pdo, $name, $category, $subCategory, $unit, $threshold)]);
        }
        exit;
    }

    // PT-3: Alt Kategoriye ait kritik esik ve birim bilgisini dondur (Yoksa otomatik olustur)
    if ($islem === 'get_alt_kategori_bilgi') {
        $kategori    = trim($_GET['kategori'] ?? '');
        $altKategori = trim($_GET['alt_kategori'] ?? '');

        if (!empty($kategori) && !empty($altKategori)) {
            $tip = urunTipiGetir($pdo, $kategori, $altKategori)
                ?? ['id' => '', 'name' => $altKategori, 'default_unit' => 'Adet', 'min_threshold' => 1.00];
            echo json_encode($tip);
            exit;
        }

        echo json_encode(['id' => '', 'name' => $altKategori, 'default_unit' => 'Adet', 'min_threshold' => 1.00]);
        exit;
    }

    // ────────────────────────────────────────────────────────────────────────

    // 0. BARKOD SORGUSU (Lokal Veritabanı Öğrenme İçin)
    if ($islem === 'barkod_getir') {
        $barkod = trim($_GET['barkod'] ?? '');
        echo json_encode(barkodBilgisi($pdo, $barkod) ?? ['bulunamadi' => true]);
        exit;
    }

    // 0.1 BARKOD VEYA İSİMLE STOKTA ARAMA (Hızlı Tüketim İçin)
    elseif ($islem === 'barkodla_stok_bul') {
        $barkod = is_string($_GET['barkod'] ?? null) ? trim($_GET['barkod']) : '';
        $q      = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        if ($barkod === '' && $q === '') { echo json_encode([]); exit; }

        $sql = "SELECT p.id, p.name, p.brand, p.product_type, p.quantity, p.unit, p.expiry_date, p.is_opened,
                c.name as city_name, l.name as loc_name, r.name as room_name, cab.name as cab_name
                FROM products p
                JOIN cabinets cab ON p.cabinet_id = cab.id
                JOIN rooms r ON cab.room_id = r.id
                JOIN locations l ON r.location_id = l.id
                JOIN cities c ON l.city_id = c.id
                WHERE p.quantity > 0";
        if ($barkod !== '') {
            $sql .= " AND p.barcode = ?";
            $params = [$barkod];
        } else {
            $sql .= " AND (p.barcode = ? OR CONCAT_WS(' ', p.name, p.brand, p.sub_category, p.product_type) LIKE ?)";
            $params = [$q, likeKacir($q)];
        }
        if (!yoneticiMi()) {
            $sql .= " AND l.city_id IN (SELECT city_id FROM user_city_assignments WHERE user_id = ?)";
            $params[] = $_SESSION['user_id'];
        }

        // Önce açık paketler, sonra en yakın SKT'ler, en son süresizler
        $sql .= " ORDER BY p.is_opened DESC, (p.expiry_date IS NULL) ASC, p.expiry_date ASC, p.name ASC LIMIT 50";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        echo json_encode($stmt->fetchAll());
        exit;
    }

    // 1. MEKANLARI GETİR (Sıralı)
    elseif ($islem === 'get_mekanlar') {
        $cityId  = $_GET['id'] ?? '';
        $isAdmin = ($_SESSION['role'] ?? '') === 'ADMIN';
        if (!$isAdmin) {
            $stmt = $pdo->prepare("SELECT l.id, l.name FROM locations l JOIN user_city_assignments uca ON l.city_id = uca.city_id WHERE l.city_id = ? AND uca.user_id = ?");
            $stmt->execute([$cityId, $_SESSION['user_id']]);
        } else {
            $stmt = $pdo->prepare("SELECT id, name FROM locations WHERE city_id = ?");
            $stmt->execute([$cityId]);
        }
        $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        turkceSirala($data, 'name');
        echo json_encode($data);
        exit;
    }
    
    // 2. ODALARI GETİR (Sıralı)
    elseif ($islem === 'get_odalar') {
        $locId   = $_GET['id'] ?? '';
        $isAdmin = ($_SESSION['role'] ?? '') === 'ADMIN';
        if (!$isAdmin) {
            $stmt = $pdo->prepare("SELECT r.id, r.name FROM rooms r JOIN locations l ON r.location_id = l.id JOIN user_city_assignments uca ON l.city_id = uca.city_id WHERE r.location_id = ? AND uca.user_id = ?");
            $stmt->execute([$locId, $_SESSION['user_id']]);
        } else {
            $stmt = $pdo->prepare("SELECT id, name FROM rooms WHERE location_id = ?");
            $stmt->execute([$locId]);
        }
        $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        turkceSirala($data, 'name');
        echo json_encode($data);
        exit;
    }
    
    // 3. DOLAPLARI GETİR (Sıralı)
    elseif ($islem === 'get_dolaplar') {
        $roomId  = $_GET['id'] ?? '';
        $isAdmin = ($_SESSION['role'] ?? '') === 'ADMIN';
        if (!$isAdmin) {
            $stmt = $pdo->prepare("SELECT cab.id, cab.name FROM cabinets cab JOIN rooms r ON cab.room_id = r.id JOIN locations l ON r.location_id = l.id JOIN user_city_assignments uca ON l.city_id = uca.city_id WHERE cab.room_id = ? AND uca.user_id = ?");
            $stmt->execute([$roomId, $_SESSION['user_id']]);
        } else {
            $stmt = $pdo->prepare("SELECT id, name FROM cabinets WHERE room_id = ?");
            $stmt->execute([$roomId]);
        }
        $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        turkceSirala($data, 'name');
        echo json_encode($data);
        exit;
    }
    
    // 4. DOLAP DETAY
    elseif ($islem === 'get_dolap_detay') {
        $cabId   = $_GET['id'] ?? '';
        $isAdmin = ($_SESSION['role'] ?? '') === 'ADMIN';
        if (!$isAdmin) {
            $stmt = $pdo->prepare("SELECT cab.* FROM cabinets cab JOIN rooms r ON cab.room_id = r.id JOIN locations l ON r.location_id = l.id JOIN user_city_assignments uca ON l.city_id = uca.city_id WHERE cab.id = ? AND uca.user_id = ?");
            $stmt->execute([$cabId, $_SESSION['user_id']]);
        } else {
            $stmt = $pdo->prepare("SELECT * FROM cabinets WHERE id = ?");
            $stmt->execute([$cabId]);
        }
        $dolap = $stmt->fetch(PDO::FETCH_ASSOC);
        echo json_encode($dolap ?: []);
        exit;
    }
    
    // 5. ALT KATEGORİLERİ GETİR (Sıralı)
    elseif ($islem === 'get_alt_kategoriler') {
        $name = $_GET['name'] ?? '';

        $stmt = $pdo->prepare("SELECT sub_categories FROM categories WHERE name = ? LIMIT 1");
        $stmt->execute([$name]);
        $cat = $stmt->fetch(PDO::FETCH_ASSOC);

        $subCats = [];
        if ($cat && !empty($cat['sub_categories'])) {
            $subCats = explode(',', $cat['sub_categories']);
            $subCats = array_map('trim', $subCats);
            $subCats = array_filter($subCats, fn($v) => $v !== '');
            turkceSirala($subCats);
        }

        echo json_encode(array_values($subCats));
        exit;
    }

    // 6. HIZLI TÜKETİM
    elseif ($islem === 'hizli_tuket') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['success'=>false,'error'=>'POST gerekli.']); exit; }
        $id = $_POST['id'] ?? '';
        // CSRF: GET veya POST'tan al (güvenlik için POST tercih edilir)
        $token = $_POST['csrf_token'] ?? '';
        if (!csrfGecerliMi($token)) {
            echo json_encode(['success' => false, 'error' => 'Güvenlik hatası. Sayfayı yenileyin.']);
            exit;
        }

        if (empty($id)) {
            echo json_encode(['success' => false, 'error' => 'Geçersiz ürün ID.']);
            exit;
        }
        
        $adet = isset($_POST['adet']) ? (float)$_POST['adet'] : 1;
        if ($adet <= 0) $adet = 1;

        $pdo->beginTransaction();

        // IDOR Koruması: Ürünün kullanıcının yetkili şehrine ait olduğunu doğrula
        $isAdmin = ($_SESSION['role'] ?? '') === 'ADMIN';
        if ($isAdmin) {
            $stmtInfo = $pdo->prepare("SELECT p.id, p.name, p.unit, p.quantity FROM products p WHERE p.id = ? FOR UPDATE");
            $stmtInfo->execute([$id]);
        } else {
            $stmtInfo = $pdo->prepare("SELECT p.id, p.name, p.unit, p.quantity FROM products p
                JOIN cabinets cab ON p.cabinet_id = cab.id
                JOIN rooms r ON cab.room_id = r.id
                JOIN locations l ON r.location_id = l.id
                JOIN user_city_assignments uca ON l.city_id = uca.city_id AND uca.user_id = ?
                WHERE p.id = ? FOR UPDATE");
            $stmtInfo->execute([$_SESSION['user_id'], $id]);
        }
        $urunInfo = $stmtInfo->fetch(PDO::FETCH_ASSOC);

        if ($urunInfo) {
            $mevcutMiktar = (float)$urunInfo['quantity'];
            if ($mevcutMiktar <= 0) {
                $pdo->rollBack();
                echo json_encode(['success' => false, 'error' => 'Bu ürünün stoğu zaten bitmiş.']);
                exit;
            }
            $tuketilenMiktar = min($mevcutMiktar, $adet);
            $yeniMiktar      = max(0, $mevcutMiktar - $adet);

            $stmtCons = $pdo->prepare("INSERT INTO consumption_history (product_id, urun_adi, marka, birim, city_id, user_id, amount, consumed_at)
                SELECT p.id, p.name, p.brand, p.unit, l.city_id, ?, ?, NOW()
                FROM products p
                JOIN cabinets cab ON p.cabinet_id = cab.id
                JOIN rooms r ON cab.room_id = r.id
                JOIN locations l ON r.location_id = l.id
                WHERE p.id = ?");
            $stmtCons->execute([$_SESSION['user_id'], $tuketilenMiktar, $id]);
            $tuketimId = (int)$pdo->lastInsertId();

            $update = $pdo->prepare("UPDATE products SET quantity = ? WHERE id = ?");
            $update->execute([$yeniMiktar, $id]);
            
            if (function_exists('auditLog')) {
                auditLog('TÜKETİM', "{$urunInfo['name']} ürününden {$tuketilenMiktar} {$urunInfo['unit']} hızlı tüketildi.");
            }
            
            $pdo->commit();

            echo json_encode([
                'success'     => true, 
                'yeni_miktar' => $yeniMiktar, 
                'birim'       => $urunInfo['unit'],
                'dusulen'     => $tuketilenMiktar,
                'tuketim_id'  => $tuketimId
            ]);
        } else {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'error' => 'Ürün bulunamadı veya bu işlem için yetkiniz yok.']);
        }
        exit;
    }
    
    // 6.1 TÜKETİMİ GERİ AL (yalnızca işlemi yapan kişi, 10 dakika içinde, bir kez)
    elseif ($islem === 'tuketim_geri_al') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['success'=>false,'error'=>'POST gerekli.']); exit; }
        if (!csrfGecerliMi($_POST['csrf_token'] ?? '')) {
            echo json_encode(['success' => false, 'error' => 'Güvenlik hatası. Sayfayı yenileyin.']);
            exit;
        }

        $pdo->beginTransaction();
        $sql = "SELECT ch.id, ch.product_id, ch.amount, p.name, p.unit
                FROM consumption_history ch
                JOIN products p ON ch.product_id = p.id
                JOIN cabinets cab ON p.cabinet_id = cab.id
                JOIN rooms r ON cab.room_id = r.id
                JOIN locations l ON r.location_id = l.id
                WHERE ch.id = ? AND ch.user_id = ? AND ch.consumed_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)";
        $params = [(int)($_POST['tuketim_id'] ?? 0), $_SESSION['user_id']];
        if (($_SESSION['role'] ?? '') !== 'ADMIN') {
            $sql .= " AND l.city_id IN (SELECT city_id FROM user_city_assignments WHERE user_id = ?)";
            $params[] = $_SESSION['user_id'];
        }
        $stmt = $pdo->prepare($sql . " FOR UPDATE");
        $stmt->execute($params);
        $kayit = $stmt->fetch();

        if (!$kayit) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'error' => 'Bu işlem artık geri alınamaz.']);
            exit;
        }

        $pdo->prepare("DELETE FROM consumption_history WHERE id = ?")->execute([$kayit['id']]);
        $pdo->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?")->execute([$kayit['amount'], $kayit['product_id']]);
        $stmt = $pdo->prepare("SELECT quantity FROM products WHERE id = ?");
        $stmt->execute([$kayit['product_id']]);
        $yeniMiktar = (float)$stmt->fetchColumn();
        auditLog('TÜKETİM', "{$kayit['name']} ürününde " . (float)$kayit['amount'] . " {$kayit['unit']} tüketim geri alındı.");
        $pdo->commit();

        echo json_encode(['success' => true, 'yeni_miktar' => $yeniMiktar, 'birim' => $kayit['unit']]);
        exit;
    }

    // 7. HIZLI TRANSFER (Düzeltildi)
    elseif ($islem === 'hizli_transfer') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['success'=>false,'error'=>'POST gerekli.']); exit; }
        $id = $_POST['id'] ?? '';
        // CSRF: POST veya GET'ten al
        $token = $_POST['csrf_token'] ?? '';
        if (!csrfGecerliMi($token)) {
            echo json_encode(['success' => false, 'error' => 'Güvenlik hatası. Sayfayı yenileyin.']);
            exit;
        }

        if (empty($id)) {
            echo json_encode(['success' => false, 'error' => 'Geçersiz ürün ID.']);
            exit;
        }

        $amount      = isset($_POST['amount']) ? (float)$_POST['amount'] : 0;
        $new_cab_id  = $_POST['new_cab_id'] ?? '';
        $shelf_param = $_POST['shelf_location'] ?? '';

        if ($amount <= 0 || empty($new_cab_id)) {
            echo json_encode(['success' => false, 'error' => 'Geçersiz miktar veya dolap seçimi.']);
            exit;
        }

        $isAdmin = ($_SESSION['role'] ?? '') === 'ADMIN';

        $pdo->beginTransaction();

        try {
            // IDOR: Kaynak ürünün kullanıcıya ait olduğunu doğrula
            if ($isAdmin) {
                $stmt_current = $pdo->prepare("SELECT * FROM products WHERE id = ? FOR UPDATE");
                $stmt_current->execute([$id]);
            } else {
                $stmt_current = $pdo->prepare("SELECT p.* FROM products p
                    JOIN cabinets cab ON p.cabinet_id = cab.id
                    JOIN rooms r ON cab.room_id = r.id
                    JOIN locations l ON r.location_id = l.id
                    JOIN user_city_assignments uca ON l.city_id = uca.city_id AND uca.user_id = ?
                    WHERE p.id = ? FOR UPDATE");
                $stmt_current->execute([$_SESSION['user_id'], $id]);
            }
            $urun = $stmt_current->fetch(PDO::FETCH_ASSOC);
            
            if (!$urun) {
                throw new Exception('Ürün bulunamadı veya bu işlem için yetkiniz yok.');
            }

            if ($new_cab_id === $urun['cabinet_id']) {
                throw new Exception('Hedef dolap zaten mevcut dolap.');
            }

            if ($amount > (float)$urun['quantity']) {
                throw new Exception('Yetersiz stok.');
            }
            
            // IDOR: Hedef dolabın kullanıcıya ait olduğunu doğrula
            $new_cab_name = erisilebilirDolapAdi($pdo, $new_cab_id, 'transfer');
            if ($new_cab_name === null) {
                throw new Exception('Hedef dolap bulunamadı veya bu dolaba transfer için yetkiniz yok.');
            }

            $new_source_qty = max(0, (float)$urun['quantity'] - $amount);

            $checkSql = "SELECT id FROM products 
                         WHERE cabinet_id = ? 
                           AND name = ? 
                           AND (brand = ? OR (brand IS NULL AND ? IS NULL))
                           AND (expiry_date = ? OR (expiry_date IS NULL AND ? IS NULL))
                           AND unit = ? AND is_opened = ?";
            
            $checkStmt = $pdo->prepare($checkSql);
            $checkStmt->execute([
                $new_cab_id, 
                $urun['name'], 
                $urun['brand'], 
                $urun['brand'],
                $urun['expiry_date'], 
                $urun['expiry_date'],
                $urun['unit'],
                $urun['is_opened']
            ]);
            $existingProduct = $checkStmt->fetch(PDO::FETCH_ASSOC);

            $target_shelf = $shelf_param !== '' 
                ? $shelf_param 
                : ($urun['shelf_location'] ?? null);

            $hedefId   = $existingProduct['id'] ?? null;
            $tamami    = $new_source_qty <= 0;
            if ($hedefId) {
                $pdo->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?")->execute([$amount, $hedefId]);
            } elseif (!$tamami) {
                // Aynı ürünün yeni dolaptaki kaydı
                urunOlustur($pdo, array_merge(
                    array_diff_key($urun, ['id' => 1, 'created_at' => 1]),
                    ['cabinet_id' => $new_cab_id, 'shelf_location' => $target_shelf, 'quantity' => $amount]
                ));
            }

            if (!$tamami) {
                $pdo->prepare("UPDATE products SET quantity = ? WHERE id = ?")->execute([$new_source_qty, $id]);
            } elseif ($hedefId) {
                // Tamamı mevcut kayda eklendi: kaynak satır kalkar, tüketim geçmişi hedefe geçer
                $pdo->prepare("UPDATE consumption_history SET product_id = ? WHERE product_id = ?")->execute([$hedefId, $id]);
                $pdo->prepare("DELETE FROM products WHERE id = ?")->execute([$id]);
            } else {
                // Tamamı taşındı: aynı kayıt yeni dolaba geçer
                $pdo->prepare("UPDATE products SET cabinet_id = ?, shelf_location = ? WHERE id = ?")->execute([$new_cab_id, $target_shelf, $id]);
            }

            if (function_exists('auditLog')) {
                $rafText = $target_shelf ? " (Raf/Bölüm: {$target_shelf})" : "";
                auditLog(
                    'TRANSFER', 
                    "{$urun['name']} ({$amount} {$urun['unit']}) '$new_cab_name' dolabına transfer edildi{$rafText}."
                );
            }

            $pdo->commit();
            
            echo json_encode([
                'success'        => true, 
                'amount'         => $amount, 
                'unit'           => $urun['unit'],
                'new_cab_name'   => $new_cab_name,
                'new_source_qty' => $new_source_qty
            ]);

        } catch (PDOException $e) {
            $pdo->rollBack();
            sistemLogla("Transfer PDO Hatası: " . $e->getMessage(), 'ERROR');
            echo json_encode(['success' => false, 'error' => 'Transfer sırasında bir veritabanı hatası oluştu.']);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    // 8. PDF RAPORU İÇİN ÜRÜN LİSTESİ (yalnızca "PDF İndir"e basılınca istenir)
    elseif ($islem === 'rapor_urunler') {
        $sql = "SELECT p.name, p.brand, p.category, p.quantity, p.unit, p.expiry_date, p.is_opened
                FROM products p
                LEFT JOIN cabinets c ON p.cabinet_id = c.id
                LEFT JOIN rooms r ON c.room_id = r.id
                LEFT JOIN locations l ON r.location_id = l.id
                WHERE p.quantity > 0";
        $params = [];
        if (!empty($_SESSION['aktif_sehir_id'])) {
            $sql .= " AND l.city_id = ?";
            $params[] = $_SESSION['aktif_sehir_id'];
        }
        if (($_SESSION['role'] ?? '') !== 'ADMIN') {
            $sql .= " AND l.city_id IN (SELECT city_id FROM user_city_assignments WHERE user_id = ?)";
            $params[] = $_SESSION['user_id'];
        }
        $sql .= " ORDER BY (p.expiry_date IS NULL) ASC, p.expiry_date ASC, p.id ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC), JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    sistemLogla("Ajax Hatası: " . $e->getMessage(), 'ERROR');
    echo json_encode(['success' => false, 'error' => 'Bir hata oluştu. Lütfen tekrar deneyin.']);
}
?>