
<?php
session_start();
$p=json_decode(file_get_contents("posts.json"),true);
array_unshift($p,[
"user"=>$_SESSION['u'],
"text"=>htmlspecialchars($_POST['text']),
"time"=>time()
]);
file_put_contents("posts.json",json_encode($p,JSON_PRETTY_PRINT));
header("Location: index.php");
?>
