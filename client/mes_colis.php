<?php
require_once '../config/database.php'; 
require_once '../includes/colis_fonctions.php';

$id_client = colis_verifier_role('client');
$sql = "SELECT c.id_commande, c.date_creation, c.montant_estime, c.montant_final,
               k.localite_retrait, k.destination, k.nom_destinataire, k.Tel_destinataire, c.statut,
               l.nom AS livreur_nom, l.prenom AS livreur_prenom, l.tel AS livreur_tel
        FROM commande c
        INNER JOIN colis k ON k.id_commande = c.id_commande
        LEFT JOIN utilisateur l ON l.id_utilisateur = k.id_livreur
        WHERE c.id_utilisateur = ? AND c.type_service = 'colis'
        ORDER BY c.date_creation DESC";
$req = $pdo->prepare($sql);
$req->execute(array($id_client));
$liste_colis = $req->fetchAll(PDO::FETCH_ASSOC);

$titre_page = 'Mes colis';
$liens = array('Taxi' => 'reserver_taxi.php', 'Envoyer un colis' => 'envoyer_colis.php', 'Paiements' => 'paiement.php', 'Mon profil' => '../profil.php', 'Déconnexion' => COLIS_PAGE_LOGOUT);
include '../includes/entete.php';
?>

<?php if (count($liste_colis) == 0) { ?>

    <p>Vous n'avez encore envoyé aucun colis. <a href="envoyer_colis.php">Faire une demande</a></p>

<?php } else { ?>

    <div class="tableau-defilant">
        <table class="tableau">
            <tr>
                <th>N°</th>
                <th>Date</th>
                <th>Récupération</th>
                <th>Livraison</th>
                <th>Destinataire</th>
                <th>Montant</th>
                <th>Livreur</th>
                <th>Statut</th>
            </tr>

            <?php foreach ($liste_colis as $c) { ?>
                <?php
                if ($c['montant_final'] != null) {
                    $montant = number_format($c['montant_final'], 0, ',', ' ') . ' FCFA';
                } elseif ($c['montant_estime'] != null) {
                    $montant = number_format($c['montant_estime'], 0, ',', ' ') . ' FCFA';
                } else {
                    $montant = 'À définir';
                }

                if ($c['livreur_nom'] != null) {
                    $livreur = $c['livreur_prenom'] . ' ' . $c['livreur_nom'] . ' (' . $c['livreur_tel'] . ')';
                } else {
                    $livreur = '-';
                }
                ?>
                <tr>
                    <td><?php echo (int)$c['id_commande']; ?></td>
                    <td><?php echo colis_e(colis_date($c['date_creation'])); ?></td>
                    <td><?php echo colis_e($c['localite_retrait']); ?></td>
                    <td><?php echo colis_e($c['destination']); ?></td>
                    <td><?php echo colis_e($c['nom_destinataire']); ?><br><?php echo colis_e($c['Tel_destinataire']); ?></td>
                    <td><?php echo colis_e($montant); ?></td>
                    <td><?php echo colis_e($livreur); ?></td>
                    <td><?php echo colis_badge($c['statut']); ?></td>
                </tr>
            <?php } ?>
        </table>
    </div>

<?php } ?>

<?php include '../includes/pied.php'; ?>
