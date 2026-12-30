<?php
session_start();
require "config/database.php";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $req = $pdo->prepare("SELECT * FROM utilisateur WHERE tel = ? OR email = ?");
  $req->execute([$_POST["identifiant"], $_POST["identifiant"]]);
  $user = $req->fetch();

  if ($user && password_verify($_POST["mot_de_passe"], $user["mot_de_passe"])) {
    session_regenerate_id(true);
    $_SESSION["id"] = $user["id_utilisateur"];
    $_SESSION["role"] = $user["role"];
  header("Location: profil.php");
    exit;
  } else {
    echo "Identifiant ou mot de passe incorrect";
  }
}
?>
<meta charset="utf-8">
<style>
  body { font-family: Arial; background: #e8f0fe; color: #111; max-width: 400px; margin: 30px auto; padding: 0 15px; }
  input { display: block; width: 100%; box-sizing: border-box; padding: 10px; margin: 5px 0 15px; }
  button { padding: 10px 18px; background: #1a56c4; color: white; border: none; border-radius: 5px; }
</style>
<h1>Connexion</h1>
<form method="post">
  Téléphone ou e-mail : <input name="identifiant" required><br>
  Mot de passe : <input type="password" name="mot_de_passe" required><br>
  <button type="submit">Se connecter</button>
</form>
