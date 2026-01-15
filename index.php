<?php
session_start();
$users = json_decode(file_get_contents("users.json"), true);
$posts = json_decode(file_get_contents("posts.json"), true);
$invites = [];

$is_logged_in = isset($_SESSION['u']);
$current_user = $is_logged_in ? $_SESSION['u'] : null;

// Handle Actions
if ($_POST) {
    // Login
    if (isset($_POST['login'])) {
        $u = $_POST['user'];
        $p = $_POST['pass'];
        if (isset($users[$u]) && $users[$u]['pass'] == $p) {
            $_SESSION['u'] = $u;
            header("Location: index.php");
            exit;
        }
    }
    // Update Profile (including username change)
    if (isset($_POST['update_profile']) && $is_logged_in) {
        $new_user = strtolower(trim($_POST['new_username']));
        $bio = htmlspecialchars($_POST['bio']);
        $pfp = $_POST['pfp'];

        if ($new_user !== $current_user) {
            if (isset($users[$new_user])) {
                $error = "username already taken!";
            } else {
                // Transfer user data
                $users[$new_user] = $users[$current_user];
                unset($users[$current_user]);
                
                // Update all posts and replies
                foreach ($posts as &$p) {
                    if ($p['user'] === $current_user) $p['user'] = $new_user;
                    foreach ($p['replies'] as &$r) {
                        if ($r['user'] === $current_user) $r['user'] = $new_user;
                    }
                    if (isset($p['voters'][$current_user])) {
                        $p['voters'][$new_user] = $p['voters'][$current_user];
                        unset($p['voters'][$current_user]);
                    }
                }
                $_SESSION['u'] = $new_user;
                $current_user = $new_user;
            }
        }

        if (!isset($error)) {
            $users[$current_user]['bio'] = $bio;
            $users[$current_user]['pfp'] = $pfp;
            file_put_contents("users.json", json_encode($users, JSON_PRETTY_PRINT));
            file_put_contents("posts.json", json_encode($posts, JSON_PRETTY_PRINT));
            header("Location: index.php");
            exit;
        }
    }
    // Voting
    if (isset($_POST['vote']) && $is_logged_in) {
        $post_id = $_POST['post_id'];
        $type = $_POST['type'];
        foreach ($posts as &$p) {
            if ($p['id'] == $post_id) {
                if (!isset($p['voters'])) $p['voters'] = [];
                if (isset($p['voters'][$current_user])) break;
                if ($type == 'up') { $p['upvotes']++; $p['voters'][$current_user] = 'up'; }
                else if ($type == 'down') { $p['downvotes']++; $p['voters'][$current_user] = 'down'; }
                break;
            }
        }
        file_put_contents("posts.json", json_encode($posts, JSON_PRETTY_PRINT));
        header("Location: index.php");
        exit;
    }
    // Reply Voting
    if (isset($_POST['reply_vote']) && $is_logged_in) {
        $post_id = $_POST['post_id'];
        $reply_idx = $_POST['reply_idx'];
        foreach ($posts as &$p) {
            if ($p['id'] == $post_id) {
                if (!isset($p['replies'][$reply_idx]['voters'])) $p['replies'][$reply_idx]['voters'] = [];
                if (!isset($p['replies'][$reply_idx]['upvotes'])) $p['replies'][$reply_idx]['upvotes'] = 0;
                
                if (isset($p['replies'][$reply_idx]['voters'][$current_user])) break;
                
                $p['replies'][$reply_idx]['upvotes']++;
                $p['replies'][$reply_idx]['voters'][$current_user] = true;
                break;
            }
        }
        file_put_contents("posts.json", json_encode($posts, JSON_PRETTY_PRINT));
        header("Location: index.php");
        exit;
    }
    // Reply
    if (isset($_POST['reply']) && $is_logged_in) {
        $post_id = $_POST['post_id'];
        $reply_text = htmlspecialchars($_POST['reply_text']);
        foreach ($posts as &$p) {
            if ($p['id'] == $post_id) {
                $p['replies'][] = [
                    "user" => $current_user,
                    "text" => $reply_text,
                    "time" => time(),
                    "upvotes" => 0,
                    "voters" => []
                ];
                break;
            }
        }
        file_put_contents("posts.json", json_encode($posts, JSON_PRETTY_PRINT));
        header("Location: index.php");
        exit;
    }
}

// Search logic
$search_query = $_GET['q'] ?? '';
$sort_by = $_GET['sort'] ?? 'latest';

$filtered_posts = $posts;
if ($search_query) {
    $filtered_posts = array_filter($posts, function($p) use ($search_query) {
        return str_contains(strtolower($p['text']), strtolower($search_query)) || 
               str_contains(strtolower($p['user']), strtolower($search_query));
    });
}

// Sort logic
usort($filtered_posts, function($a, $b) use ($sort_by) {
    if ($sort_by === 'top') {
        return ($b['upvotes'] - $b['downvotes']) - ($a['upvotes'] - $a['downvotes']);
    } elseif ($sort_by === 'replies') {
        return count($b['replies']) - count($a['replies']);
    } else { // latest
        return $b['time'] - $a['time'];
    }
});

function ago($t) {
    $d = time() - $t;
    if ($d < 60) return "$d sec ago";
    if ($d < 3600) return floor($d / 60) . " min ago";
    return floor($d / 3600) . " hr ago";
}
?>
<!DOCTYPE html>
<html>
<head>
    <title></title>
    <link rel="stylesheet" href="style.css">
    <link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
    <style>
        .reply-box { margin-left: 60px; border-left: 2px solid #eee; padding-left: 10px; margin-top: 5px; font-size: 12px; display: flex; align-items: flex-start; }
        .reply-content { flex: 1; }
        .reply-meta { margin-top: 2px; }
        .show-more { margin-left: 60px; color: #00f; cursor: pointer; font-size: 11px; margin-top: 5px; display: flex; align-items: center; gap: 3px; }
        .show-more:hover { text-decoration: underline; }
        .show-more .arrow { font-size: 8px; }
        .vote-btns { display: flex; gap: 5px; margin-top: 5px; }
        .vote-btn { background: none; border: 1px solid #ccc; font-size: 10px; cursor: pointer; border-radius: 3px; }
        .bio-text { font-style: italic; color: #666; font-size: 11px; margin-bottom: 10px; }
        .profile-edit { background: #f9f9f9; padding: 10px; border: 1px solid #ddd; margin-bottom: 15px; }
        .search-bar { margin: 10px 0; display: flex; gap: 5px; }
        .search-bar input { flex: 1; padding: 5px; }
        .sort-options { font-size: 11px; margin-top: 5px; font-weight: normal; color: #666; }
        .sort-options a { text-decoration: none; color: #00f; margin: 0 2px; }
        .sort-options a.active { font-weight: bold; color: #000; text-decoration: none; pointer-events: none; }
        .error { color: red; font-size: 11px; }
        .invite-section { margin-top: 10px; padding: 10px; background: #eef; border: 1px solid #ccf; }
    </style>
</head>
<body>
<div class="container">
    <header>
        <div class="header-content">
            <nav>
                <a href="index.php" class="logo-nav">
                    <img src="logo.png" width="150px">
                </a>
                <a href="index.php">home</a>
                <a href="https://owo.xo.je">owo</a>
                <a href="help.php">help</a>
                <div class="header-search">
                    <form method="get" action="index.php">
                        <input name="q" placeholder="Search..." value="<?= htmlspecialchars($search_query ?? '') ?>">
                    </form>
                </div>
                <?php if($is_logged_in): ?>
                    <a href="logout.php">sign out</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <div class="columns">
        <div class="left">
            <h3 class="section-title">
                what ur friends are doing. <span class="sub">(over the last 24 hours)</span>
                <div class="sort-options">
                    sort by: 
                    <a href="?sort=latest&q=<?= urlencode($search_query) ?>" class="<?= $sort_by == 'latest' ? 'active' : '' ?>">latest</a> | 
                    <a href="?sort=top&q=<?= urlencode($search_query) ?>" class="<?= $sort_by == 'top' ? 'active' : '' ?>">top</a> | 
                    <a href="?sort=replies&q=<?= urlencode($search_query) ?>" class="<?= $sort_by == 'replies' ? 'active' : '' ?>">most replied</a>
                </div>
            </h3>
            <div class="feed">
                <?php foreach($filtered_posts as $p): ?>
                <div class="post">
                    <div class="pfp">
                        <img src="<?= $users[$p['user']]['pfp'] ?? 'default.png'.$p['user'] ?>" alt="<?= $p['user'] ?>">
                    </div>
                    <div class="post-content">
                        <span class="user"><?= $p['user'] ?></span>
                        <div class="text"><?= $p['text'] ?></div>
                        <div class="vote-btns">
                            <form method="post" style="display:inline">
                                <input type="hidden" name="vote" value="1">
                                <input type="hidden" name="post_id" value="<?= $p['id'] ?>">
                                <button name="type" value="up" class="vote-btn">▲ <?= $p['upvotes'] ?></button>
                                <button name="type" value="down" class="vote-btn">▼ <?= $p['downvotes'] ?></button>
                            </form>
                        </div>
                        <span class="time">(<?= ago($p['time']) ?>)</span>
                        
                        <?php if(!empty($p['replies'])): ?>
                        <div class="replies-container" id="replies-<?= $p['id'] ?>">
                            <?php 
                            $first_reply = $p['replies'][0];
                            $remaining_count = count($p['replies']) - 1;
                            ?>
                            <div class="reply-box">
                                <img src="<?= $users[$first_reply['user']]['pfp'] ?? 'default.png'.$first_reply['user'] ?>" style="width:30px; height:30px; vertical-align:middle; margin-right:8px; border:1px solid #ccc;">
                                <div class="reply-content">
                                    <strong><?= $first_reply['user'] ?>:</strong> <?= $first_reply['text'] ?> <span class="time">(<?= ago($first_reply['time']) ?>)</span>
                                    <div class="reply-meta">
                                        <form method="post" style="display:inline">
                                            <input type="hidden" name="reply_vote" value="1">
                                            <input type="hidden" name="post_id" value="<?= $p['id'] ?>">
                                            <input type="hidden" name="reply_idx" value="0">
                                            <button class="vote-btn" style="padding:1px 4px; font-size:9px">▲ <?= $first_reply['upvotes'] ?? 0 ?></button>
                                        </form>
                                    </div>
                                </div>
                            </div>

                            <?php if($remaining_count > 0): ?>
                            <div class="show-more" onclick="unrollReplies('<?= $p['id'] ?>')">
                                <span class="arrow">▼</span> unroll <?= $remaining_count ?> more
                            </div>
                            <div class="hidden-replies" style="display:none;">
                                <?php for($i=1; $i<count($p['replies']); $i++): $r = $p['replies'][$i]; ?>
                                <div class="reply-box">
                                    <img src="<?= $users[$r['user']]['pfp'] ?? 'https://i.pravatar.cc/30?u='.$r['user'] ?>" style="width:30px; height:30px; vertical-align:middle; margin-right:8px; border:1px solid #ccc;">
                                    <div class="reply-content">
                                        <strong><?= $r['user'] ?>:</strong> <?= $r['text'] ?> <span class="time">(<?= ago($r['time']) ?>)</span>
                                        <div class="reply-meta">
                                            <form method="post" style="display:inline">
                                                <input type="hidden" name="reply_vote" value="1">
                                                <input type="hidden" name="post_id" value="<?= $p['id'] ?>">
                                                <input type="hidden" name="reply_idx" value="<?= $i ?>">
                                                <button class="vote-btn" style="padding:1px 4px; font-size:9px">▲ <?= $r['upvotes'] ?? 0 ?></button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                                <?php endfor; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <?php if($is_logged_in): ?>
                        <form method="post" style="margin-top:5px">
                            <input type="hidden" name="reply" value="1">
                            <input type="hidden" name="post_id" value="<?= $p['id'] ?>">
                            <input name="reply_text" placeholder="reply..." style="font-size:10px; width:70%">
                            <button style="font-size:10px">Reply</button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="right">
            <?php if(!$is_logged_in): ?>
            <div class="login-section">
                <h3>login to ranni</h3>
                <form method="post">
                    <input type="hidden" name="login" value="1">
                    <input name="user" placeholder="username"><br>
                    <input name="pass" type="password" placeholder="password"><br>
                    <button>login</button>
                </form>
            </div>
            <?php else: ?>
            <div class="profile-edit">
                <h3>my Profile</h3>
                <?php if(isset($error)): ?><div class="error"><?= $error ?></div><?php endif; ?>
                <div class="bio-text"><?= $users[$current_user]['bio'] ?? 'No bio yet.' ?></div>
                <form method="post">
                    <input type="hidden" name="update_profile" value="1">
                    <label style="font-size:10px">username:</label><br>
                    <input name="new_username" value="<?= $current_user ?>" style="width:90%; font-size:10px"><br>
                    <label style="font-size:10px">profile pic:</label><br>
                    <input name="pfp" value="<?= $users[$current_user]['pfp'] ?>" style="width:90%; font-size:10px"><br>
                    <label style="font-size:10px">bio:</label><br>
                    <textarea name="bio" style="width:90%; height:40px; font-size:10px"><?= $users[$current_user]['bio'] ?></textarea><br>
                    <button style="font-size:10px">update Profile</button>
                </form>
            </div>

            <div class="post-section">
                <h3>what are you doing?</h3>
                <form method="post" action="post.php" id="post-form">
                    <div id="editor" style="height: 150px;"></div>
                    <input type="hidden" name="text" id="post-text">
                    <div class="char-count">0/100000</div>
                    <button type="submit">send</button>
                </form>
            </div>
            <?php endif; ?>

            <div class="sidebar-info">
                <h4>what is ranni?!</h4>
                <p>A dumb micro-blogging site which is still under-construction.</p>
                <p>mail mee: <span class="off">vee@child.pizza</span></p>
            </div>
            <div class="friends-section">
                <div class="waiting-box">
                    <div class="waiting-header">↓ USE THESE USERS AND PASSWRD</div>
                    <div class="waiting-item">
                        <img src="https://owo.xo.je/gif/jfbXbLu.gif" class="tiny-pfp">
                        <a href="#" class="user-link">herbie</a> <span class="cancel">1234</span>
                    </div>
                    <div class="waiting-item">
                        <img src="https://owo.xo.je/gif/jfbXbLu.gif" class="tiny-pfp">
                        <a href="#" class="user-link">mudman</a> <span class="cancel">mudman</span>
                    </div>
                </div>
                <p class="friends-tip">ranni is still under work so use the <b>users</b> mentioned above!!! >w< to get started with.</p>
                
                        <span class="star">☆</span>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if($is_logged_in): ?>
<script src="https://cdn.quilljs.com/1.3.6/quill.js"></script>
<script>
  var quill = new Quill('#editor', {
    theme: 'snow',
    modules: {
      toolbar: [
        [{ 'header': [1, 2, false] }],
        ['bold', 'italic', 'underline', 'strike'],
        ['blockquote', 'code-block'],
        [{ 'list': 'ordered'}, { 'list': 'bullet' }],
        [{ 'script': 'sub'}, { 'script': 'super' }],
        [{ 'indent': '-1'}, { 'indent': '+1' }],
        ['link', 'image', 'video'],
        ['clean']
      ]
    }
  });
  var form = document.getElementById('post-form');
  form.onsubmit = function() {
    var textInput = document.getElementById('post-text');
    var html = quill.root.innerHTML;
    if (quill.getText().trim().length > 100000) {
        alert("Text limit exceeded!");
        return false;
    }
    textInput.value = html;
  };
  quill.on('text-change', function() {
    var text = quill.getText().trim();
    document.querySelector('.char-count').innerText = text.length + "/100000";
  });

  function unrollReplies(postId) {
    var container = document.getElementById('replies-' + postId);
    var hidden = container.querySelector('.hidden-replies');
    var btn = container.querySelector('.show-more');
    hidden.style.display = 'block';
    btn.style.display = 'none';
  }
</script>
<?php endif; ?>
</body>
</html>
