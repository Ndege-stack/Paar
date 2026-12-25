<?php
function list_page(PDO $db, string $sql, array $params): array
{
    $page = max(1, min(100000, (int)($_GET['page'] ?? 1)));
    $stmt = $db->prepare($sql.' LIMIT 51 OFFSET '.(($page - 1)*50));
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    $more = count($rows) > 50;
    if ($more) array_pop($rows);
    return [$rows,$page,$more];
}

function list_navigation(int $page, bool $more, string $search): void
{
    if (!$more && $page === 1) return;
    $link = fn($n) => e('?'.http_build_query(['page'=>$n,'q'=>$search]));
    echo '<nav aria-label="Result pages">';
    if ($page > 1) echo '<a class="btn" href="'.$link($page-1).'">Previous</a>';
    echo ' Page '.$page.' ';
    if ($more) echo '<a class="btn" href="'.$link($page+1).'">Next</a>';
    echo '</nav>';
}
