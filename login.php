
<?php
session_start();
$u=json_decode(file_get_contents("users.json"),true);
if($_POST){
 if(isset($u[$_POST['user']]) && $u[$_POST['user']]['pass']==$_POST['pass']){
  $_SESSION['u']=$_POST['user'];
  header("Location: index.php");
 }
}
?>
<form method="post">
User <input name="user"><br>
Pass <input name="pass" type="password"><br>
<button>Login</button>
</form>
