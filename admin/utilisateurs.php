<?php
session_start();
require "../config/database.php";

if (($_SESSION["role"] ?? "") !== "admin") {
  header("Location: ../connexion.php");
  exit;
}
$_SESSION["jeton"] ??= bin2hex(random_bytes(16));

if ($_SERVER["REQUEST_METHOD"] === "POST" && $_POST["jeton"] === $_SESSION["jeton"]
    && $_POST["id"] != $_SESSION["id"]) {
  if ($_POST["action"] === "supprimer") {
    $req = $pdo->prepare("DELETE FROM utilisateur WHERE id_utilisateur = ?");
    $req->execute([$_POST["id"]]);
  } else {
    $req = $pdo->prepare("UPDATE utilisateur SET role = ? WHERE id_utilisateur = ?");
    $req->execute([$_POST["role"], $_POST["id"]]);
  }
}
$users = $pdo->query("SELECT * FROM utilisateur")->fetchAll();
?>
<meta charset="utf-8">
<h1>Liste des utilisateurs</h1>

<?php foreach ($users as $u) { ?>
  <form method="post">
    <?= htmlspecialchars($u["nom"] . " " . $u["prenom"] . " - " . $u["tel"] . " - " . $u["role"]) ?>
    <input type="hidden" name="id" value="<?= $u["id_utilisateur"] ?>">
    <input type="hidden" name="jeton" value="<?= $_SESSION["jeton"] ?>">
    <select name="role">
      <option>client</option>
      <option>chauffeur</option>
      <option>livreur</option>
      <option>admin</option>
    </select>
    <button name="action" value="changer">Changer le rôle</button>
    <button name="action" value="supprimer">Supprimer</button>
  </form>
<?php } ?>

<a href="../deconnexion.php">Se déconnecter</a>