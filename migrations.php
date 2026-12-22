<?php
// migrations.php - Şema güncellemeleri
// Yapılan sürüm veritabanındaki app_meta tablosunda tutulur; her sürüm YALNIZCA BİR KEZ çalışır.
// Yeni bir değişiklik eklerken: SEMA_SURUMU'nu (db.php) artırın ve aşağıya yeni bir "if ($surum < N)" bloğu ekleyin.

function kolonVarMi(PDO $pdo, $tablo, $kolon) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    $stmt->execute([$tablo, $kolon]);
    return $stmt->fetchColumn() > 0;
}

// Yeni sütunlar, karşılaştırılacakları sütunla aynı harmanlamayı (collation) kullanmalı;
// yoksa farklı kurulumlarda "Illegal mix of collations" hatası oluşur.
function harmanlama(PDO $pdo, $tablo, $kolon) {
    $stmt = $pdo->prepare("SELECT CHARACTER_SET_NAME, COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    $stmt->execute([$tablo, $kolon]);
    $s = $stmt->fetch(PDO::FETCH_NUM);
    return $s && $s[0] ? "CHARACTER SET {$s[0]} COLLATE {$s[1]}" : "CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
}

// Yedekten dönme gibi nedenlerle PRIMARY KEY / AUTO_INCREMENT özelliğini yitirmiş sayaç tablolarını onarır
function sayacOnar(PDO $pdo, $tablo) {
    $stmt = $pdo->prepare("SELECT EXTRA, COLUMN_KEY FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'id'");
    $stmt->execute([$tablo]);
    $s = $stmt->fetch(PDO::FETCH_NUM);
    if (!$s || stripos($s[0], 'auto_increment') !== false) return;
    // Bu id'lere başka tablo bağlı değildir; yinelenen veya 0 olanlar güvenle yeniden numaralanır
    if ($s[1] === 'PRI') {
        $pdo->exec("UPDATE `$tablo` SET id = (SELECT m FROM (SELECT COALESCE(MAX(id), 0) + 1 AS m FROM `$tablo`) x) WHERE id = 0");
        $pdo->exec("ALTER TABLE `$tablo` MODIFY `id` INT NOT NULL AUTO_INCREMENT");
    } else {
        $pdo->exec("ALTER TABLE `$tablo` DROP COLUMN `id`");
        $pdo->exec("ALTER TABLE `$tablo` ADD COLUMN `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST");
    }
    sistemLogla("Tablo sayacı onarıldı: $tablo", 'INFO');
}

// Tabloda verilen adda bir anahtar (index) yoksa ekler; PRIMARY için ad 'PRIMARY' verilir
function anahtarEkle(PDO $pdo, $tablo, $ad, $tanim) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?");
    $stmt->execute([$tablo, $ad]);
    if ($stmt->fetchColumn() == 0) migrasyonDene($pdo, "ALTER TABLE `$tablo` ADD $tanim");
}

// Başarısız olursa uygulamayı durdurmayan adımlar (loglanır)
function migrasyonDene(PDO $pdo, $sql) {
    try {
        $pdo->exec($sql);
    } catch (PDOException $e) {
        sistemLogla("Migration adımı atlandı: " . $e->getMessage(), 'WARNING');
    }
}

function migrasyonlariCalistir(PDO $pdo) {
    // Aynı anda gelen istekler migration'ı iki kez çalıştırmasın
    $pdo->query("SELECT GET_LOCK('stok_takip_migrasyon', 30)")->fetchColumn();
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `app_meta` (
            `anahtar` VARCHAR(50)  NOT NULL,
            `deger`   VARCHAR(255) NOT NULL,
            PRIMARY KEY (`anahtar`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $surum = (int)$pdo->query("SELECT deger FROM app_meta WHERE anahtar = 'sema_surumu'")->fetchColumn();

        if ($surum < 6) {
            foreach (['consumption_history', 'audit_logs', 'user_city_assignments', 'login_attempts'] as $tablo) {
                sayacOnar($pdo, $tablo);
            }
            // Birincil anahtarı kaybolmuş ana tablolar (bağlantıların kurulabilmesi için gereklidir)
            foreach (['users', 'cities', 'locations', 'rooms', 'cabinets', 'categories', 'products'] as $tablo) {
                anahtarEkle($pdo, $tablo, 'PRIMARY', 'PRIMARY KEY (`id`)');
            }
        }

        if ($surum < 1) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
                id INT AUTO_INCREMENT PRIMARY KEY,
                ip_address VARCHAR(45) NOT NULL,
                username VARCHAR(100) NOT NULL,
                attempts INT DEFAULT 1,
                locked_until DATETIME NULL,
                last_attempt DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY ip_user_unique (ip_address, username)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            // Kritik eşiğin paket değil CİNS bazında tutulduğu tablo
            $pdo->exec("CREATE TABLE IF NOT EXISTS `product_types` (
                `id`            VARCHAR(30)   NOT NULL,
                `name`          VARCHAR(100)  NOT NULL,
                `category`      VARCHAR(100)  NOT NULL DEFAULT '',
                `sub_category`  VARCHAR(100)  NOT NULL DEFAULT '',
                `default_unit`  VARCHAR(30)   NOT NULL DEFAULT 'Adet',
                `min_threshold` DECIMAL(10,2) NOT NULL DEFAULT 1.00,
                `created_at`    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_product_type_name` (`name`, `category`, `sub_category`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            if (!kolonVarMi($pdo, 'products', 'product_type_id')) {
                $pdo->exec("ALTER TABLE `products`
                    ADD COLUMN `product_type_id` VARCHAR(30) NULL DEFAULT NULL AFTER `product_type`,
                    ADD INDEX `idx_product_type_id` (`product_type_id`)");
            }
            $pdo->exec("UPDATE `products` SET `product_type` = `sub_category` WHERE (`product_type` IS NULL OR `product_type` = '') AND `sub_category` != ''");
            $pdo->exec("ALTER TABLE `notifications` MODIFY COLUMN `days_remaining` INT(11) NULL DEFAULT NULL");

            // Çift oluşmuş ürün tipleri ve eski kategori adları
            migrasyonDene($pdo, "UPDATE `products` SET `product_type_id` = 'pt_6abfbbccadce9' WHERE `product_type_id` = 'pt_6abfeb9ebd240'");
            migrasyonDene($pdo, "UPDATE `products` SET `product_type_id` = 'pt_6abfbbccae02a' WHERE `product_type_id` = 'pt_6abfebea56933'");
            migrasyonDene($pdo, "DELETE FROM `product_types` WHERE `id` IN ('pt_6abfeb9ebd240', 'pt_6abfebea56933')");
            foreach ([
                'Kişisel Bakım & Kozmetik' => 'Kişisel Bakım ve Kozmetik',
                'Et & Tavuk & Balık'       => 'Et/Tavuk/Balık',
                'Fırın & Pastacılık'       => 'Fırın ve Pastacılık',
                'Ev Gereçleri & Sarf'      => 'Ev Gereçleri ve Sarf',
                'Diyet & Fit Yaşam'        => 'Diyet ve Fit Yaşam',
            ] as $eski => $yeni) {
                migrasyonDene($pdo, "UPDATE `product_types` SET `category` = " . $pdo->quote($yeni) . " WHERE `category` = " . $pdo->quote($eski));
            }
            // NOT: Tüm birim ve eşikleri "Adet / 1.00" yapan eski v3 ve v6 adımları bilerek kaldırıldı.
            // Her yeni oturumda çalışıp kullanıcının ayarlarını siliyordu. Aynı işlem gerektiğinde
            // Kategoriler > "Tümünü Akıllı Optimize Et" düğmesiyle elle yapılabilir.

            // "Beni hatırla" anahtarına sunucu tarafında son kullanma tarihi
            if (!kolonVarMi($pdo, 'users', 'remember_token_expires')) {
                $pdo->exec("ALTER TABLE `users` ADD COLUMN `remember_token_expires` DATETIME NULL DEFAULT NULL AFTER `remember_token`");
                $pdo->exec("UPDATE `users` SET `remember_token_expires` = DATE_ADD(NOW(), INTERVAL 30 DAY) WHERE `remember_token` IS NOT NULL");
            }

            // Kullanıcı silinince eklediği ürünlerin de silinmesine yol açan CASCADE kuralını kaldır
            $fk = $pdo->query("SELECT CONSTRAINT_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS
                WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'products'
                  AND REFERENCED_TABLE_NAME = 'users' AND DELETE_RULE = 'CASCADE'")->fetchColumn();
            if ($fk) {
                migrasyonDene($pdo, "ALTER TABLE `products` DROP FOREIGN KEY `" . str_replace('`', '``', $fk) . "`");
                migrasyonDene($pdo, "ALTER TABLE `products` ADD CONSTRAINT `fk_products_user` FOREIGN KEY (`added_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT");
            }

            // Liste ve analiz ekranlarının kullandığı indeksler
            migrasyonDene($pdo, "ALTER TABLE `notifications` ADD INDEX `idx_urun_okundu` (`product_id`, `is_read`)");
            migrasyonDene($pdo, "ALTER TABLE `consumption_history` ADD INDEX `idx_consumed_at` (`consumed_at`)");
            migrasyonDene($pdo, "ALTER TABLE `audit_logs` ADD INDEX `idx_created_at` (`created_at`)");
            migrasyonDene($pdo, "ALTER TABLE `users` ADD INDEX `idx_remember_token` (`remember_token`)");

            $pdo->exec("INSERT INTO app_meta (anahtar, deger) VALUES ('bildirim_son', '0') ON DUPLICATE KEY UPDATE deger = '0'");
            $pdo->exec("INSERT INTO app_meta (anahtar, deger) VALUES ('sema_surumu', '1') ON DUPLICATE KEY UPDATE deger = '1'");
        }

        if ($surum < 2) {
            // Bildirimler: SKT uyarısı ürüne, stok uyarısı cins + şehre bağlıdır
            if (!kolonVarMi($pdo, 'notifications', 'tur')) {
                $pdo->exec("ALTER TABLE `notifications`
                    ADD COLUMN `tur` VARCHAR(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'skt' AFTER `id`,
                    ADD COLUMN `grup` VARCHAR(60) " . harmanlama($pdo, 'product_types', 'id') . " NULL DEFAULT NULL AFTER `tur`,
                    ADD COLUMN `city_id` VARCHAR(50) " . harmanlama($pdo, 'cities', 'id') . " NULL DEFAULT NULL AFTER `grup`,
                    ADD INDEX `idx_grup_sehir` (`grup`, `city_id`)");
            }

            // Tüketim geçmişi ürün silinse de kalır: ürünün o anki bilgileri kayda yazılır
            if (!kolonVarMi($pdo, 'consumption_history', 'urun_adi')) {
                $pdo->exec("ALTER TABLE `consumption_history`
                    ADD COLUMN `urun_adi` VARCHAR(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL AFTER `product_id`,
                    ADD COLUMN `marka` VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL AFTER `urun_adi`,
                    ADD COLUMN `birim` VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL AFTER `marka`,
                    ADD COLUMN `city_id` VARCHAR(50) " . harmanlama($pdo, 'cities', 'id') . " NULL DEFAULT NULL AFTER `birim`");
            }
            $pdo->exec("UPDATE consumption_history ch
                JOIN products p ON ch.product_id = p.id
                JOIN cabinets c ON p.cabinet_id = c.id
                JOIN rooms r ON c.room_id = r.id
                JOIN locations l ON r.location_id = l.id
                SET ch.urun_adi = p.name, ch.marka = p.brand, ch.birim = p.unit, ch.city_id = l.city_id
                WHERE ch.urun_adi IS NULL");

            $fk = $pdo->query("SELECT CONSTRAINT_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS
                WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'consumption_history'
                  AND REFERENCED_TABLE_NAME = 'products' AND DELETE_RULE = 'CASCADE'")->fetchColumn();
            if ($fk) {
                $pdo->exec("ALTER TABLE `consumption_history` DROP FOREIGN KEY `" . str_replace('`', '``', $fk) . "`");
            }
            $pdo->exec("ALTER TABLE `consumption_history` MODIFY COLUMN `product_id` VARCHAR(50) " . harmanlama($pdo, 'products', 'id') . " NULL DEFAULT NULL");
            $pdo->exec("UPDATE consumption_history ch LEFT JOIN products p ON ch.product_id = p.id SET ch.product_id = NULL WHERE p.id IS NULL");
            migrasyonDene($pdo, "ALTER TABLE `consumption_history` ADD CONSTRAINT `fk_tuketim_urun` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL");

            $pdo->exec("UPDATE app_meta SET deger = '0' WHERE anahtar = 'bildirim_son'");
            $pdo->exec("UPDATE app_meta SET deger = '2' WHERE anahtar = 'sema_surumu'");
        }

        if ($surum < 3) {
            // Tüketimi kimin yaptığı: "Geri al" yalnızca işlemi yapan kişiye açıktır
            if (!kolonVarMi($pdo, 'consumption_history', 'user_id')) {
                $pdo->exec("ALTER TABLE `consumption_history`
                    ADD COLUMN `user_id` VARCHAR(50) " . harmanlama($pdo, 'users', 'id') . " NULL DEFAULT NULL AFTER `city_id`");
            }
            $pdo->exec("UPDATE app_meta SET deger = '3' WHERE anahtar = 'sema_surumu'");
        }

        if ($surum < 4) {
            // Şifre sıfırlama bağlantıları (anahtarın kendisi değil, SHA-256 özeti saklanır)
            $pdo->exec("CREATE TABLE IF NOT EXISTS `password_resets` (
                `token_hash` CHAR(64) NOT NULL,
                `user_id`    VARCHAR(50) " . harmanlama($pdo, 'users', 'id') . " NULL DEFAULT NULL,
                `ip_address` VARCHAR(45) NOT NULL,
                `expires_at` DATETIME NOT NULL,
                `used_at`    DATETIME NULL DEFAULT NULL,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`token_hash`),
                KEY `idx_kullanici` (`user_id`, `created_at`),
                KEY `idx_ip` (`ip_address`, `created_at`),
                CONSTRAINT `fk_sifirlama_kullanici` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("UPDATE app_meta SET deger = '4' WHERE anahtar = 'sema_surumu'");
        }

        if ($surum < 5) {
            // Kategori bağı ad yerine kimlikle kurulur; ad değişince kayıtlar kopmaz
            foreach (['products', 'product_types'] as $tablo) {
                if (!kolonVarMi($pdo, $tablo, 'category_id')) {
                    $pdo->exec("ALTER TABLE `$tablo` ADD COLUMN `category_id` VARCHAR(50) " . harmanlama($pdo, 'categories', 'id') . " NULL DEFAULT NULL AFTER `category`");
                    migrasyonDene($pdo, "ALTER TABLE `$tablo` ADD CONSTRAINT `fk_{$tablo}_kategori` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL");
                }
            }
            require_once __DIR__ . '/uygulama/urun.php';
            kategorileriBagla($pdo);
            $pdo->exec("UPDATE app_meta SET deger = '5' WHERE anahtar = 'sema_surumu'");
        }

        if ($surum < 6) {
            // Kalıcı barkod hafızası: ürün bitse veya silinse de barkod tanınır
            $pdo->exec("CREATE TABLE IF NOT EXISTS `barcode_catalog` (
                `barcode`         VARCHAR(50)   NOT NULL,
                `name`            VARCHAR(200)  NOT NULL,
                `brand`           VARCHAR(100)  NULL,
                `category`        VARCHAR(100)  NOT NULL,
                `sub_category`    VARCHAR(100)  NOT NULL DEFAULT '',
                `product_type`    VARCHAR(100)  NULL,
                `product_type_id` VARCHAR(30)   NULL,
                `unit`            VARCHAR(50)   NOT NULL DEFAULT 'Adet',
                `min_quantity`    DECIMAL(10,2) NOT NULL DEFAULT 1.00,
                `created_at`      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at`      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`barcode`),
                KEY `idx_barcode_cat_name` (`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("INSERT IGNORE INTO barcode_catalog (barcode, name, brand, category, sub_category, product_type, product_type_id, unit, min_quantity)
                SELECT barcode, name, brand, category, sub_category, product_type, product_type_id, unit, min_quantity
                FROM products WHERE barcode IS NOT NULL AND barcode != '' ORDER BY created_at DESC");
            $pdo->exec("UPDATE app_meta SET deger = '6' WHERE anahtar = 'sema_surumu'");
        }

        if ($surum < 7) {
            anahtarEkle($pdo, 'users', 'username', 'UNIQUE KEY `username` (`username`)');
            $pdo->exec("DELETE a FROM user_city_assignments a JOIN user_city_assignments b
                ON a.user_id = b.user_id AND a.city_id = b.city_id AND a.id > b.id");
            anahtarEkle($pdo, 'user_city_assignments', 'user_city_unique', 'UNIQUE KEY `user_city_unique` (`user_id`, `city_id`)');

            // Dışa/içe aktarma sırasında kaybolmuş tablo bağlantılarını geri kur.
            // (tablo, sütun, üst tablo, silme kuralı). Önce sahipsiz kalmış bildirimler temizlenir.
            $pdo->exec("DELETE n FROM notifications n LEFT JOIN products p ON n.product_id = p.id WHERE p.id IS NULL");
            foreach ([
                ['rooms', 'location_id', 'locations', 'CASCADE'],
                ['cabinets', 'room_id', 'rooms', 'CASCADE'],
                ['products', 'cabinet_id', 'cabinets', 'CASCADE'],
                ['products', 'added_by_user_id', 'users', 'RESTRICT'],
                ['notifications', 'product_id', 'products', 'CASCADE'],
                ['user_city_assignments', 'user_id', 'users', 'CASCADE'],
                ['user_city_assignments', 'city_id', 'cities', 'CASCADE'],
            ] as list($tablo, $sutun, $ust, $kural)) {
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME = ?");
                $stmt->execute([$tablo, $sutun, $ust]);
                if ($stmt->fetchColumn() == 0) {
                    migrasyonDene($pdo, "ALTER TABLE `$tablo` ADD CONSTRAINT `fk_{$tablo}_{$ust}` FOREIGN KEY (`$sutun`) REFERENCES `$ust` (`id`) ON DELETE $kural");
                }
            }
            $pdo->exec("UPDATE app_meta SET deger = '7' WHERE anahtar = 'sema_surumu'");
        }
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('stok_takip_migrasyon')")->fetchColumn();
    }
}
