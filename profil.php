<?php
session_start();
require "config/database.php";
if (!isset($_SESSION["id"])) {
  header("Location: connexion.php");
  exit;
}
if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $req = $pdo->prepare("UPDATE utilisateur SET nom = ?, prenom = ?, tel = ?, email = ? WHERE id_utilisateur = ?");
  try {
    $req->execute([$_POST["nom"], $_POST["prenom"], $_POST["tel"], $_POST["email"] ?: null, $_SESSION["id"]]);
    echo "Profil mis à jour";
  } catch (PDOException $e) {
    if ($e->getCode() != 23000) throw $e;
    echo "Ce numéro ou e-mail est déjà utilisé";
  }
}
$req = $pdo->prepare("SELECT * FROM utilisateur WHERE id_utilisateur = ?");
$req->execute([$_SESSION["id"]]);
$u = $req->fetch();
?>
<meta charset="utf-8">
<style>
  body { font-family: Arial; background: #fff4e5; color: #111; max-width: 400px; margin: 30px auto; padding: 0 15px; }
  input { display: block; width: 100%; box-sizing: border-box; padding: 10px; margin: 5px 0 15px; }
  button { padding: 10px 18px; background: #9a4d00; color: white; border: none; border-radius: 5px; }
</style>
<h1>Mon profil</h1>
<form method="post">
  Nom : <input name="nom" value="<?= htmlspecialchars($u["nom"]) ?>" required><br>
  Prénom : <input name="prenom" value="<?= htmlspecialchars($u["prenom"]) ?>" required><br>
  Téléphone : <input name="tel" value="<?= htmlspecialchars($u["tel"]) ?>" required><br>
  E-mail : <input type="email" name="email" value="<?= htmlspecialchars($u["email"] ?? "") ?>"><br>
  <button type="submit">Modifier</button>
</form>
<a href="deconnexion.php">Se déconnecter</a>