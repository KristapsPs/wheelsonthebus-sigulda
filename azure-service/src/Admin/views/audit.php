<?php /** @var array $rows */ ?>
<h1>Izmaiņu žurnāls</h1>
<table class="list">
  <thead><tr><th>Laiks</th><th>Lietotājs</th><th>Darbība</th><th>Objekts</th><th>Detaļas</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td class="small"><?= $e($r['at']) ?></td><td class="small"><?= $e($r['user_name']) ?></td><td><?= $e($r['action']) ?></td><td><?= $e($r['entity'] . ' ' . $r['entity_id']) ?></td><td class="small muted"><?= $e(mb_substr($r['detail'], 0, 200)) ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
