<?php
require "config/database.php";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $mdp = password_hash($_POST["mot_de_passe"], PASSWORD_DEFAULT);
  $sql = "INSERT INTO utilisateur (nom, prenom, tel, email, mot_de_passe)
          VALUES (?, ?, ?, ?, ?)";
  try {
    $req = $pdo->prepare($sql);
    $req->execute([$_POST["nom"], $_POST["prenom"], $_POST["tel"], $_POST["email"] ?: null, $mdp]);
    header("Location: connexion.php");
    exit;
  } catch (PDOException $e) {
    if ($e->getCode() != 23000) throw $e;
    echo "Ce numéro ou e-mail est déjà utilisé";
  }
}
?>
<meta charset="utf-8">
<style>
  body { font-family: Arial; background: #e9f7ef; color: #111; max-width: 400px; margin: 30px auto; padding: 0 15px; }
  input { display: block; width: 100%; box-sizing: border-box; padding: 10px; margin: 5px 0 15px; }
  button { padding: 10px 18px; background: #176b30; color: white; border: none; border-radius: 5px; }
</style>
<h1>Inscription</h1>
<form method="post">
  Nom : <input name="nom" required><br>
  Prénom : <input name="prenom" required><br>
  Téléphone : <input name="tel" required><br>
  E-mail : <input type="email" name="email"><br>
  Mot de passe : <input type="password" name="mot_de_passe" required><br>
  <button type="submit">S'inscrire</button>
</form>

