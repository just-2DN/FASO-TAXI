<?php
require_once __DIR__ . '/_bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
 admin_verify_csrf();
 try {
  $id=filter_var($_POST['id_paiement']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$adminId=(int)$_SESSION['id'];
  if($id===false)throw new InvalidArgumentException('Identifiant de paiement invalide.');
  if(($_POST['action']??'')==='validate'){$paymentService->validatePayment($id,$adminId);admin_flash('Paiement validé.');}
  elseif(($_POST['action']??'')==='reject'){$paymentService->rejectPayment($id,$adminId);admin_flash('Paiement rejeté.');}
  else{throw new InvalidArgumentException('Action inconnue.');}
 } catch(Throwable $e){admin_flash_exception($e, 'Impossible de traiter ce paiement.');}
 header('Location: paiements.php');exit;
}
$rows=$paymentService->findAll();
admin_layout_start('Validation des paiements');
?>
<section class="panel"><h2>Paiements reçus</h2><table><thead><tr><th>Commande</th><th>Client</th><th>Type</th><th>Montant</th><th>Mode</th><th>Référence</th><th>Statut</th><th>Décision</th></tr></thead><tbody>
<?php foreach($rows as $p): ?><tr><td>#<?= h($p['id_commande']) ?></td><td><?= h(($p['client_nom']??'').' '.($p['client_prenom']??'')) ?></td><td><?= h($p['type_paiement']) ?></td><td><?= h($p['montant']) ?> F</td><td><?= h($p['mode_paiement']) ?></td><td><?= h($p['reference_transaction']??'—') ?></td><td><?= h($p['statut_paiement']) ?></td><td><?php if($p['statut_paiement']==='en_attente'): ?><form method="post" style="display:flex;gap:6px"><input type="hidden" name="csrf_token" value="<?= h(admin_csrf_token()) ?>"><input type="hidden" name="id_paiement" value="<?= h($p['id_paiement']) ?>"><button name="action" value="validate">Valider</button><button class="danger" name="action" value="reject">Rejeter</button></form><?php else: ?>Traité<?php endif ?></td></tr><?php endforeach ?>
<?php if(!$rows): ?><tr><td colspan="8">Aucun paiement enregistré.</td></tr><?php endif ?></tbody></table></section>
<?php admin_layout_end(); ?>