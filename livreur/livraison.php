<?php
require_once '../config/database.php'; 
require_once '../includes/colis_fonctions.php';
require_once '../includes/security.php';

$id_livreur = colis_verifier_role('livreur');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    app_verify_csrf();

    $id_commande = (int)colis_post('id_commande');
    $action = colis_post('action');

    if ($id_commande > 0 && $action == 'recuperer') {
        $req = $pdo->prepare(
            "UPDATE commande c INNER JOIN colis k ON k.id_commande = c.id_commande "
            . "SET c.statut = 'en_cours' "
            . "WHERE c.id_commande = ? AND c.type_service = 'colis' "
            . "AND k.id_livreur = ? AND c.statut = 'acceptee'"
        );
        $req->execute(array($id_commande, $id_livreur));

        if ($req->rowCount() == 1) {
            colis_message("Récupération du colis confirmée.");
        } else {
            colis_message("Action impossible pour ce colis.", 'erreur');
        }

    } elseif ($id_commande > 0 && $action == 'livrer') {
        $req = $pdo->prepare(
            "UPDATE commande c INNER JOIN colis k ON k.id_commande = c.id_commande "
            . "SET c.statut = 'terminee', c.montant_final = c.montant_estime "
            . "WHERE c.id_commande = ? AND c.type_service = 'colis' "
            . "AND k.id_livreur = ? AND c.statut = 'en_cours'"
        );
        $req->execute(array($id_commande, $id_livreur));

        if ($req->rowCount() == 1) {
            colis_message("Remise du colis confirmée.");
        } else {
            colis_message("Action impossible pour ce colis.", 'erreur');
        }
    }

    header('Location: livraison.php');
    exit();
}

$sql = "SELECT c.id_commande,
               k.localite_retrait, k.destination, k.nom_destinataire, k.Tel_destinataire, k.Description, c.statut,
               u.nom, u.prenom, u.tel AS telephone
        FROM colis k
        INNER JOIN commande c ON c.id_commande = k.id_commande
        INNER JOIN utilisateur u ON u.id_utilisateur = c.id_utilisateur
        WHERE c.type_service = 'colis' AND k.id_livreur = ? AND c.statut IN ('acceptee', 'en_cours')
        ORDER BY c.date_creation DESC";
$req = $pdo->prepare($sql);
$req->execute(array($id_livreur));
$en_cours = $req->fetchAll(PDO::FETCH_ASSOC);

$sql = "SELECT c.id_commande,
               k.localite_retrait, k.destination, k.nom_destinataire, c.statut,
               u.nom, u.prenom
        FROM colis k
        INNER JOIN commande c ON c.id_commande = k.id_commande
        INNER JOIN utilisateur u ON u.id_utilisateur = c.id_utilisateur
        WHERE c.type_service = 'colis' AND k.id_livreur = ? AND c.statut = 'terminee'
        ORDER BY c.date_creation DESC";
$req = $pdo->prepare($sql);
$req->execute(array($id_livreur));
$historique = $req->fetchAll(PDO::FETCH_ASSOC);

$titre_page = 'Mes livraisons';
$liens = array('Demandes' => 'demandes.php', 'Mon profil' => '../profil.php', 'Déconnexion' => COLIS_PAGE_LOGOUT);
include '../includes/entete.php';
?>

<h2>Livraisons en cours</h2>

<?php if (count($en_cours) == 0) { ?>

    <p>Aucune livraison en cours.</p>

<?php } else { ?>

    <div class="grille">
        <?php foreach ($en_cours as $l) { ?>
            <div class="carte">
                <h3>Livraison n°<?php echo (int)$l['id_commande']; ?> <?php echo colis_badge($l['statut']); ?></h3>
                <p><strong>Client :</strong> <?php echo colis_e($l['prenom'] . ' ' . $l['nom']); ?> (<?php echo colis_e($l['telephone']); ?>)</p>
                <p><strong>Récupération :</strong> <?php echo colis_e($l['localite_retrait']); ?></p>
                <p><strong>Livraison :</strong> <?php echo colis_e($l['destination']); ?></p>
                <p><strong>Destinataire :</strong> <?php echo colis_e($l['nom_destinataire']); ?> (<?php echo colis_e($l['Tel_destinataire']); ?>)</p>
                <p><strong>Colis :</strong> <?php echo nl2br(colis_e($l['Description'])); ?></p>

                <form method="post" action="livraison.php" class="actions">
                    <input type="hidden" name="csrf_token" value="<?php echo colis_e(app_csrf_token()); ?>">
                    <input type="hidden" name="id_commande" value="<?php echo (int)$l['id_commande']; ?>">

                    <?php if ($l['statut'] == 'acceptee') { ?>
                        <button type="submit" name="action" value="recuperer" class="btn btn-principal">Confirmer la récupération</button>
                    <?php } else { ?>
                        <button type="submit" name="action" value="livrer" class="btn btn-principal">Confirmer la remise</button>
                    <?php } ?>
                </form>
            </div>
        <?php } ?>
    </div>

<?php } ?>

<h2>Historique des livraisons</h2>

<?php if (count($historique) == 0) { ?>

    <p>Aucune livraison terminée.</p>

<?php } else { ?>

    <div class="tableau-defilant">
        <table class="tableau">
            <tr>
                <th>N°</th>
                <th>Client</th>
                <th>Récupération</th>
                <th>Livraison</th>
                <th>Destinataire</th>
                <th>Statut</th>
            </tr>

            <?php foreach ($historique as $h) { ?>
                <tr>
                    <td><?php echo (int)$h['id_commande']; ?></td>
                    <td><?php echo colis_e($h['prenom'] . ' ' . $h['nom']); ?></td>
                    <td><?php echo colis_e($h['localite_retrait']); ?></td>
                    <td><?php echo colis_e($h['destination']); ?></td>
                    <td><?php echo colis_e($h['nom_destinataire']); ?></td>
                    <td><?php echo colis_badge($h['statut']); ?></td>
                </tr>
            <?php } ?>
        </table>
    </div>

<?php } ?>

<?php include '../includes/pied.php'; ?>
