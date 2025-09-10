<?php
$pdo = new PDO("mysql:host=localhost;dbname=test;charset=utf8mb4", "root", "");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Pagination settings
$limit = 100; // Records per page
$stmt = $pdo->prepare("SELECT * FROM crawled_pages ORDER BY id DESC LIMIT :limit");
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->execute();
$pages = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Crawled Pages</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light py-4">

<div class="container">
    <h1 class="mb-4">Web Crawler</h1>

    <!-- Crawl Form -->
    <form method="post" action="crawl.php" class="row g-3 mb-5">
        <div class="col-md-8">
            <input type="url" name="url" class="form-control" required placeholder="https://example.com">
        </div>
        <div class="col-md-4">
            <button type="submit" class="btn btn-primary w-100">Start Crawling</button>
        </div>
    </form>

    <!-- Crawled Pages List -->
    <h2 class="mb-3">Crawled Pages (<?= count($pages) ?>)</h2>
    <div class="table-responsive">
        <table class="table table-bordered table-striped align-middle">
            <thead class="table-light">
                <tr>
                    <th scope="col">#</th>
                    <th scope="col">Base URL</th>
                    <th scope="col">Page URL</th>
                    <th scope="col">Title</th>
                    <th scope="col">Description</th>
                    <th scope="col">Crawled At</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($pages as $i => $page): ?>
                    <tr>
                        <th scope="row"><?= $i + 1 ?></th>
                        <td><?= htmlspecialchars($page['base_url']) ?></td>
                        <td><a href="<?= htmlspecialchars($page['page_url']) ?>" target="_blank" class="btn btn-sm btn-outline-secondary">🔗 Visit</a></td>
                        <td><?= htmlspecialchars($page['title']) ?></td>
                        <td><?= htmlspecialchars($page['description']) ?></td>
                        <td><?= htmlspecialchars($page['created_at']) ?></td>
                        <td><a href="view.php?id=<?= $page['id'] ?>" class="btn btn-sm btn-outline-info">View HTML</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination Placeholder -->
    <!--
    <nav aria-label="Page navigation example">
        <ul class="pagination justify-content-center mt-4">
            <li class="page-item"><a class="page-link" href="#">Previous</a></li>
            <li class="page-item"><a class="page-link" href="#">1</a></li>
            <li class="page-item"><a class="page-link" href="#">2</a></li>
            <li class="page-item"><a class="page-link" href="#">Next</a></li>
        </ul>
    </nav>
    -->
</div>

<!-- Bootstrap JS (optional for interactive components) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
