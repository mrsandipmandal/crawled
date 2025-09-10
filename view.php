<?php
$pdo = new PDO("mysql:host=localhost;dbname=test;charset=utf8mb4", "root", "");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$stmt = $pdo->prepare("SELECT html FROM crawled_pages WHERE id = ?");
$stmt->execute([$id]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$row) {
    echo "Page not found.";
    exit;
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>HTML View</title>
    <style>
        body { font-family: monospace; white-space: pre-wrap; background: #f7f7f7; padding: 20px; }
        code { display: block; background: #fff; padding: 15px; border: 1px solid #ccc; }
    </style>
</head>
<body>
    <h2>HTML Content of Page ID <?= $id ?></h2>
    <code><?= htmlspecialchars($row['html']) ?></code>
</body>
</html>
