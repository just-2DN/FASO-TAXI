<?php
require_once '../config/database.php'; 
require_once '../includes/colis_fonctions.php';

$id_livreur = colis_verifier_role('livreur');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    $id_commande = (int)colis_post('id_commande');
    $action = colis_post('action');

    if ($id_commande > 0 && $action == 'accepter') {
        $req = $pdo->prepare("UPDATE colis SET statu_colis = 'acceptee', id_livreur = ?
                              WHERE id_commande = ? AND statu_colis = 'en_attente'");
        $req->execute(array($id_livreur, $id_commande));
        if ($req->rowCount() == 1) {
            colis_message("Demande acceptée. Vous la retrouverez dans « Mes livraisons ».");
        } else {
            colis_message("Cette demande n'est plus disponible.", 'erreur');
        }

    } elseif ($id_commande > 0 && $action == 'refuser') {
        $req = $pdo->prepare("UPDATE colis SET statu_colis = 'refusee'
                              WHERE id_commande = ? AND statu_colis = 'en_attente'");
        $req->execute(array($id_commande));

        if ($req->rowCount() == 1) {
            colis_message("Demande refusée.");
        } else {
            colis_message("Cette demande n'est plus disponible.", 'erreur');
        }
    }

    header('Location: demandes.php');
    exit();
}
$sql = "SELECT c.id_commande, c.date_souhaitee,
               k.localite_retrait, k.destination, k.nom_destinataire, k.Tel_destinataire, k.Description,
               u.nom, u.prenom, u.tel AS telephone
        FROM colis k
        INNER JOIN commande c ON c.id_commande = k.id_commande
        INNER JOIN utilisateur u ON u.id_utilisateur = c.id_utilisateur
        WHERE k.statu_colis = 'en_attente'
        ORDER BY c.date_creation ASC";
$req = $pdo->prepare($sql);
$req->execute();
$demandes = $req->fetchAll(PDO::FETCH_ASSOC);

$titre_page = 'Demandes de livraison';
$liens = array('Mes livraisons' => 'livraison.php', 'Mon profil' => '../profil.php', 'Déconnexion' => COLIS_PAGE_LOGOUT);
include '../includes/entete.php';
?>

<?php if (count($demandes) == 0) { ?>
    <p>Aucune demande en attente pour le moment.</p>
<?php } else { ?>

    <div class="grille">
        <?php foreach ($demandes as $d) { ?>
            <div class="carte">
                <h2>Demande n°<?php echo (int)$d['id_commande']; ?></h2>
                <p><strong>Client :</strong> <?php echo colis_e($d['prenom'] . ' ' . $d['nom']); ?> (<?php echo colis_e($d['telephone']); ?>)</p>
                <p><strong>Récupération :</strong> <?php echo colis_e($d['localite_retrait']); ?></p>
                <p><strong>Livraison :</strong> <?php echo colis_e($d['destination']); ?></p>
                <p><strong>Destinataire :</strong> <?php echo colis_e($d['nom_destinataire']); ?> (<?php echo colis_e($d['Tel_destinataire']); ?>)</p>
                <p><strong>Colis :</strong> <?php echo nl2br(colis_e($d['Description'])); ?></p>
                <p><strong>Date souhaitée :</strong> <?php echo colis_e(colis_date($d['date_souhaitee'])); ?></p>

                <form method="post" action="demandes.php" class="actions">
                    <input type="hidden" name="id_commande" value="<?php echo (int)$d['id_commande']; ?>">
                    <button type="submit" name="action" value="accepter" class="btn btn-principal">Accepter</button>
                    <button type="submit" name="action" value="refuser" class="btn btn-danger">Refuser</button>
                </form>
            </div>
        <?php } ?>
    </div>

<?php } ?>

<?php include '../includes/pied.php'; ?>
