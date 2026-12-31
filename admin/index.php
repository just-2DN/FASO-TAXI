<?php
require_once __DIR__ . '/_bootstrap.php';
$vehicles = $pdo->query("SELECT COUNT(*) FROM vehicules")->fetchColumn();
$available = $pdo->query("SELECT COUNT(*) FROM vehicules WHERE statut='disponible'")->fetchColumn();
$assignments = $pdo->query("SELECT COUNT(*) FROM affectations_vehicules WHERE statut='active'")->fetchColumn();
$pending = $pdo->query("SELECT COUNT(*) FROM paiements WHERE statut_paiement='en_attente'")->fetchColumn();
$revenue = $pdo->query("SELECT COALESCE(SUM(montant),0) FROM paiements WHERE statut_paiement='valide'")->fetchColumn();
$orders = $pdo->query("SELECT COUNT(*) FROM commandes")->fetchColumn();
admin_layout_start('Tableau de bord');
?>
<section class="cards">
<div class="card">Véhicules enregistrés<strong><?= h($vehicles) ?></strong></div>
<div class="card">Véhicules disponibles<strong><?= h($available) ?></strong></div>
<div class="card">Affectations actives<strong><?= h($assignments) ?></strong></div>
<div class="card">Paiements en attente<strong><?= h($pending) ?></strong></div>
<div class="card">Commandes<strong><?= h($orders) ?></strong></div>
<div class="card">Recettes validées<strong><?= h(number_format((float)$revenue,0,',',' ')) ?> F</strong></div>
</section>
<section class="panel"><h2>Raccourcis de gestion</h2><p><a class="button" href="chauffeurs.php">Gérer les chauffeurs</a> <a class="button" href="vehicules.php">Gérer les véhicules</a> <a class="button" href="affectations.php">Gérer les affectations</a> <a class="button" href="tarifs.php">Gérer les tarifs</a> <a class="button" href="paiements.php">Traiter les paiements</a></p><p class="muted">Les statistiques affichées sont calculées à partir des données présentes dans la base.</p></section>
<?php admin_layout_end(); ?>
