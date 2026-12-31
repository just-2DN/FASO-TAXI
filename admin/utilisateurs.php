<?php
session_start();
require "../config/database.php";
require_once "../includes/security.php";

if (($_SESSION["role"] ?? "") !== "admin") {
  header("Location: ../connexion.php");
  exit;
}

$message = '';
$roles = ["client", "chauffeur", "livreur", "admin"];
if ($_SERVER["REQUEST_METHOD"] === "POST") {
  app_verify_csrf();
  $id = filter_var($_POST["id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
  $action = $_POST["action"] ?? null;

  if ($id === false || $id === (int) $_SESSION["id"]) {
    $message = "Identifiant invalide ou opération interdite sur votre propre compte.";
  } elseif ($action === "supprimer") {
    try {
      $req = $pdo->prepare("DELETE FROM utilisateur WHERE id_utilisateur = ?");
      $req->execute([$id]);
      $message = "Compte supprimé.";
    } catch (PDOException $e) {
      if ($e->getCode() != 23000) {
        throw $e;
      }
      $message = "Impossible : ce compte possède des données associées.";
    }
  } elseif (
    $action === "changer"
    && is_string($_POST["role"] ?? null)
    && in_array($_POST["role"], $roles, true)
  ) {
    $req = $pdo->prepare("UPDATE utilisateur SET role = ? WHERE id_utilisateur = ?");
    $req->execute([$_POST["role"], $id]);
    $message = "Rôle mis à jour.";
  } else {
    $message = "Action ou rôle invalide.";
  }
}
$users = $pdo->query("SELECT id_utilisateur, nom, prenom, tel, role FROM utilisateur ORDER BY nom, prenom")->fetchAll();
function admin_user_e($value): string {
  return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Liste des utilisateurs</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
    <header class="entete">
        <h1>Liste des utilisateurs</h1>
        <nav class="menu">
            <a href="../profil.php">Mon profil</a>
            <form method="post" action="../deconnexion.php">
                <input type="hidden" name="csrf_token" value="<?= admin_user_e(app_csrf_token()) ?>">
                <button type="submit" class="bouton bouton-secondaire">Se déconnecter</button>
            </form>
        </nav>
    </header>
    <main class="conteneur">
        <?php if ($message !== ''): ?>
            <p class="message"><?= admin_user_e($message) ?></p>
        <?php endif; ?>
        <table class="tableau">
            <thead>
                <tr><th>Nom</th><th>Téléphone</th><th>Rôle</th><th>Actions</th></tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td><?= admin_user_e($u["nom"] . " " . $u["prenom"]) ?></td>
                        <td><?= admin_user_e($u["tel"]) ?></td>
                        <td><?= admin_user_e($u["role"]) ?></td>
                        <td>
                            <?php if ((int) $u["id_utilisateur"] !== (int) $_SESSION["id"]): ?>
                                <form class="formulaire-action" method="post">
                                    <input type="hidden" name="id" value="<?= admin_user_e($u["id_utilisateur"]) ?>">
                                    <input type="hidden" name="csrf_token" value="<?= admin_user_e(app_csrf_token()) ?>">
                                    <select name="role">
                                        <?php foreach ($roles as $role): ?>
                                            <option value="<?= admin_user_e($role) ?>" <?= $u["role"] === $role ? "selected" : "" ?>><?= admin_user_e($role) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button class="bouton bouton-principal" name="action" value="changer">Changer le rôle</button>
                                    <button class="bouton bouton-secondaire" name="action" value="supprimer">Supprimer</button>
                                </form>
                            <?php else: ?>
                                Compte administrateur connecté
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </main>
</body>
</html>
