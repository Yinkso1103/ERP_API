<?php
/**
 * GET /api/devis
 *
 * Retourne les devis du client authentifié.
 *
 * Headers requis :
 *   Authorization: Bearer <token>
 *   Content-Type: application/json
 *
 * Réponse succès (200) :
 *   {
 *     "success": true,
 *     "count": 2,
 *     "devis": [
 *       {
 *         "id_devis": 1,
 *         "numero_devis": "DEV-2026-00001",
 *         "type_vehicule": "moto",
 *         "marque_vehicule": "Yamaha",
 *         "modele_vehicule": "MT-07",
 *         "prix_vehicule": 7499.00,
 *         "remise": 0.00,
 *         "prix_final": 7499.00,
 *         "statut": "valide",
 *         "date_creation": "2026-03-09 19:36:15",
 *         "date_validation": "2026-03-09 23:15:11",
 *         "commentaire": "..."
 *       },
 *       ...
 *     ]
 *   }
 */

// ── Headers ────────────────────────────────────────────────
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// ── Méthode ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée. Utilisez GET.']);
    exit;
}

// ── Authentification ───────────────────────────────────────
require_once __DIR__ . '/auth_middleware.php';
$clientId = authenticate();

// ── Connexion BDD (déjà chargée par auth_middleware) ───────
require_once __DIR__ . '/../app/config/db.php';
$pdo = Db::seConnecterBdd();

// ── Récupération des infos du client ───────────────────────
$stmt = $pdo->prepare("
    SELECT id_prospect
    FROM client
    WHERE id_client = :id
    LIMIT 1
");
$stmt->bindValue(':id', $clientId, PDO::PARAM_INT);
$stmt->execute();
$client = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$client) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Client introuvable.']);
    exit;
}

// ── Récupération des devis ─────────────────────────────────
// On récupère les devis liés au prospect du client
// (un client = un prospect converti, ses devis sont liés à id_prospect)
$stmt = $pdo->prepare("
    SELECT
        id_devis,
        numero_devis,
        type_vehicule,
        marque_vehicule,
        modele_vehicule,
        CAST(prix_vehicule AS FLOAT) AS prix_vehicule,
        CAST(remise        AS FLOAT) AS remise,
        CAST(prix_final    AS FLOAT) AS prix_final,
        statut,
        date_creation,
        date_validation,
        commentaire
    FROM devis
    WHERE id_prospect = :id_prospect
      AND archive = 0
    ORDER BY date_creation DESC
");
$stmt->bindValue(':id_prospect', $client['id_prospect'], PDO::PARAM_INT);
$stmt->execute();
$devis = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Forcer les types numériques pour JSON propre
foreach ($devis as &$d) {
    $d['prix_vehicule'] = (float) $d['prix_vehicule'];
    $d['remise']        = (float) $d['remise'];
    $d['prix_final']    = (float) $d['prix_final'];
}
unset($d);

// ── Réponse ────────────────────────────────────────────────
http_response_code(200);
echo json_encode([
    'success' => true,
    'count'   => count($devis),
    'devis'   => $devis
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
