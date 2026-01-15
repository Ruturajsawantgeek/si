<?php
session_start();
if (!isset($_SESSION['u'])) {
    header("Location: login.php");
    exit;
}

$p = json_decode(file_get_contents("posts.json"), true);
$new_post = [
    "id" => uniqid(),
    "user" => $_SESSION['u'],
    "text" => $_POST['text'], // WYSIWYG already handles sanitization/formatting
    "time" => time(),
    "upvotes" => 0,
    "downvotes" => 0,
    "voters" => [],
    "replies" => []
];

array_unshift($p, $new_post);
file_put_contents("posts.json", json_encode($p, JSON_PRETTY_PRINT));
header("Location: index.php");
?>
