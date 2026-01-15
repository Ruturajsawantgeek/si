
<?php
session_start();
if(!isset($_SESSION['u'])) header("Location: login.php");

$posts=json_decode(file_get_contents("posts.json"),true);

function ago($t){
 $d=time()-$t;
 if($d<60)return "$d sec ago";
 if($d<3600)return floor($d/60)." min ago";
 return floor($d/3600)." hr ago";
}
?>
<link rel="stylesheet" href="style.css">
<div class="container">
<header>
<span class="logo">twittr</span>
 | Home | Timeline | You | Public | Invite | Settings | Help |
 <a href="logout.php">Sign out</a>
</header>

<div class="columns">
<div class="left">
<h3>What your friends are doing.</h3>
<?php foreach($posts as $p): ?>
<div class="post">
<span class="user"><?= $p['user'] ?></span>
<?= $p['text'] ?><br>
<span class="time"><?= ago($p['time']) ?></span>
</div>
<?php endforeach ?>
</div>

<div class="right">
<h3>What are you doing?</h3>
<form method="post" action="post.php">
<textarea name="text" maxlength="140"></textarea>
<button>Send</button>
</form>
</div>
</div>
</div>
