<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');

$host = 'localhost';
$dbName = '';
$user = '';
$pass = '';
$charset = 'utf8mb4';

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

// Use your hosting-provided database credentials here.
$pdo = new PDO("mysql:host=$host;dbname=$dbName;charset=$charset", $user, $pass, $options);
$pdo->exec('CREATE TABLE IF NOT EXISTS posts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    parent_id INT NULL,
    username VARCHAR(255) NOT NULL DEFAULT "Anonymous",
    title TEXT NOT NULL,
    body TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (parent_id) REFERENCES posts(id) ON DELETE CASCADE
)');

$forbiddenFile = __DIR__ . '/forbidden_words.txt';
$forbiddenWords = [];
if (is_readable($forbiddenFile)) {
    $forbiddenWords = array_filter(array_map('trim', file($forbiddenFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)));
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $body = trim($_POST['body'] ?? '');
    $username = trim($_POST['username'] ?? 'Anonymous');
    $parent_id = isset($_POST['parent_id']) && $_POST['parent_id'] !== '' ? (int)$_POST['parent_id'] : null;

    if ($body === '') {
        $error = 'Please fill in the body.';
    } elseif ($parent_id && $title !== '') {
        $error = 'Replies cannot have a title.';
    } elseif (!$parent_id && $title === '') {
        $error = 'Please fill in the title.';
    } else {
        $combined = strtolower($username . ' ' . $title . ' ' . $body);
        $matched = [];

        foreach ($forbiddenWords as $word) {
            if (preg_match('/\b' . preg_quote($word, '/') . '\b/i', $combined)) {
                $matched[] = $word;
            }
        }

        if (!empty($matched)) {
            $error = 'Post not allowed. Forbidden words found: ' . implode(', ', array_unique($matched));
        } else {
            $stmt = $pdo->prepare('INSERT INTO posts (parent_id, username, title, body) VALUES (:parent_id, :username, :title, :body)');
            $stmt->execute([':parent_id' => $parent_id, ':username' => $username, ':title' => $title, ':body' => $body]);
            $success = 'Post saved successfully.';
            $title = '';
            $body = '';
            $username = '';
        }
    }
}

$posts = $pdo->query('SELECT id, parent_id, username, title, body, created_at FROM posts ORDER BY created_at ASC')->fetchAll(PDO::FETCH_ASSOC);

// Organize into threads and replies
$threads = [];
$replies = [];
foreach ($posts as $post) {
    if ($post['parent_id'] === null) {
        $threads[$post['id']] = $post;
        $threads[$post['id']]['replies'] = [];
    } else {
        $replies[$post['id']] = $post;
        if (isset($threads[$post['parent_id']])) {
            $threads[$post['parent_id']]['replies'][] = $post;
        }
    }
}

// Sort threads by created_at DESC for display (newest first)
$sortedThreads = array_values($threads);
usort($sortedThreads, function($a, $b) {
    return strtotime($b['created_at']) - strtotime($a['created_at']);
});
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forum</title>
    <link rel="stylesheet" href="style3.css">
</head>
<body>
<div class="container">
    <h1>Forum</h1>

    <?php if (isset($_GET['reply'])): ?>
        <h2>Reply to Thread</h2>
    <?php else: ?>
        <h2>Start a New Thread</h2>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="message error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="message success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= htmlspecialchars($_SERVER['PHP_SELF']) ?>">
        <input type="hidden" name="parent_id" value="<?= htmlspecialchars($_GET['reply'] ?? '') ?>">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" value="<?= htmlspecialchars($username ?? 'Anonymous') ?>" required>

        <?php if (!isset($_GET['reply'])): ?>
        <label for="title">Title</label>
        <input type="text" id="title" name="title" value="<?= htmlspecialchars($title ?? '') ?>" required>
        <?php endif; ?>

        <label for="body">Body</label>
        <textarea id="body" name="body" rows="6" required><?= htmlspecialchars($body ?? '') ?></textarea>

        <button type="submit"><?= isset($_GET['reply']) ? 'Post Reply' : 'Start Thread' ?></button>
    </form>

    <h2>Threads</h2>

    <?php if (empty($sortedThreads)): ?>
        <p>No threads yet. Submit the form above to start a discussion.</p>
    <?php else: ?>
        <?php foreach ($sortedThreads as $thread): ?>
            <div class="thread">
                <div class="post-title"><?= htmlspecialchars($thread['title']) ?></div>
                <div class="post-meta">Posted by <?= htmlspecialchars($thread['username']) ?> on <?= htmlspecialchars($thread['created_at']) ?> <a href="?reply=<?= $thread['id'] ?>">Reply</a></div>
                <div><?= nl2br(htmlspecialchars($thread['body'])) ?></div>
                <?php if (!empty($thread['replies'])): ?>
                    <button class="see-replies-btn" id="btn-<?= $thread['id'] ?>" onclick="toggleReplies(<?= $thread['id'] ?>)">See Replies</button>
                    <div id="replies-<?= $thread['id'] ?>" style="display: none;" class="replies">
                        <?php foreach ($thread['replies'] as $reply): ?>
                            <div class="reply">
                                <div class="post-meta">Replied by <?= htmlspecialchars($reply['username']) ?> on <?= htmlspecialchars($reply['created_at']) ?></div>
                                <div><?= nl2br(htmlspecialchars($reply['body'])) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
</body>
<script>
function toggleReplies(threadId) {
    var replies = document.getElementById('replies-' + threadId);
    var button = document.getElementById('btn-' + threadId);
    if (replies.style.display === 'none') {
        replies.style.display = 'block';
        button.textContent = 'Hide Replies';
    } else {
        replies.style.display = 'none';
        button.textContent = 'See Replies';
    }
}
</script>
