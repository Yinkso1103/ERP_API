<?php
/**
 * GET /api/factures
 *
 * Retourne les factures du client authentifié.
 *
 * Headers requis :
 *   Authorization: Bearer <token>
 *   Content-Type: application/json
 *
 * Réponse succès (200) :
 *   {
 *     "success": true,
 *     "count": 1,
 *     "factures": [
 *       {
 *         "id_facture": 1,
 *         "numero_facture": "FAC-2026-00001",
 *         "numero_devis": "DEV-2026-00001",
 *         "type_vehicule": "moto",
 *         "marque_vehicule": "Yamaha",
 *         "modele_vehicule": "MT-07",
 *         "montant_ht": 6249.17,
 *         "tva": 20.00,
 *         "montant_ttc": 7499.00,
 *         "statut": "payee",
 *         "date_emission": "2026-03-10 09:00:00",
 *         "date_paiement": "2026-03-15 14:00:00"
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

// ── Connexion BDD ──────────────────────────────────────────
require_once __DIR__ . '/../app/config/db.php';
$pdo = Db::seConnecterBdd();

// ── Récupération des factures ──────────────────────────────
// JOIN avec devis pour enrichir la réponse avec les infos du véhicule
$stmt = $pdo->prepare("
    SELECT
        f.id_facture,
        f.numero_facture,
        d.numero_devis,
        d.type_vehicule,
        d.marque_vehicule,
        d.modele_vehicule,
        CAST(f.montant_ht  AS FLOAT) AS montant_ht,
        CAST(f.tva         AS FLOAT) AS tva,
        CAST(f.montant_ttc AS FLOAT) AS montant_ttc,
        f.statut,
        f.date_emission,
        f.date_paiement
    FROM facture f
    JOIN devis d ON f.id_devis = d.id_devis
    WHERE f.id_client = :id_client
    ORDER BY f.date_emission DESC
");
$stmt->bindValue(':id_client', $clientId, PDO::PARAM_INT);
$stmt->execute();
$factures = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Forcer les types numériques pour JSON propre
foreach ($factures as &$f) {
    $f['montant_ht']  = (float) $f['montant_ht'];
    $f['tva']         = (float) $f['tva'];
    $f['montant_ttc'] = (float) $f['montant_ttc'];
}
unset($f);

// ── Réponse ────────────────────────────────────────────────
http_response_code(200);
echo json_encode([
    'success'  => true,
    'count'    => count($factures),
    'factures' => $factures
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
