<?php
// uygulama/konum.php - Şehir ve dolap yetkileri

function yoneticiMi() {
    return ($_SESSION['role'] ?? '') === 'ADMIN';
}

// Kullanıcının seçebileceği şehirler (yönetici hepsini görür)
function kullaniciSehirleri($pdo) {
    if (yoneticiMi()) {
        return $pdo->query("SELECT * FROM cities ORDER BY name ASC")->fetchAll();
    }
    $stmt = $pdo->prepare("SELECT c.* FROM cities c JOIN user_city_assignments uca ON c.id = uca.city_id WHERE uca.user_id = ? ORDER BY c.name ASC");
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetchAll();
}

// Kullanıcı bu dolabı kullanabiliyorsa adını, kullanamıyorsa null verir (IDOR koruması).
// $islem yalnızca güvenlik loguna yazılır.
function erisilebilirDolapAdi($pdo, $dolapId, $islem) {
    static $onbellek = [];
    if (!is_string($dolapId) || $dolapId === '') return null;

    if (!array_key_exists($dolapId, $onbellek)) {
        $sql = "SELECT cab.name FROM cabinets cab
            JOIN rooms r ON cab.room_id = r.id
            JOIN locations l ON r.location_id = l.id
            WHERE cab.id = ?";
        $params = [$dolapId];
        if (!yoneticiMi()) {
            $sql .= " AND l.city_id IN (SELECT city_id FROM user_city_assignments WHERE user_id = ?)";
            $params[] = $_SESSION['user_id'];
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $ad = $stmt->fetchColumn();
        $onbellek[$dolapId] = $ad === false ? null : $ad;
        if ($ad === false) {
            sistemLogla("IDOR Girişimi - Yetkisiz veya olmayan dolap ($islem): user={$_SESSION['user_id']}, cabinet=$dolapId", 'SECURITY');
        }
    }
    return $onbellek[$dolapId];
}
