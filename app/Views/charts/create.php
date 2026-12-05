<?php

use App\Core\Lang;
use App\Core\Security;
use App\Models\Chart;

$e = static fn (mixed $value): string => Security::escape($value);
$url = $e(Security::url('/datasets/' . $dataset['id']));
$name = static fn (array $column): string => $column['name'] !== ''
    ? $column['name'] : Lang::get('charts.column_number', ['number' => $column['index'] + 1]);
$isNumber = static fn (array $column): bool => in_array($column['kind'], ['number', 'year'], true);
$x = isset($advice['x']) ? $name($columns[$advice['x']]) : '';
$y = $advice !== null ? $name($columns[$advice['y']]) : '';
$suggested = $advice === null ? '' : ($x === '' ? $y : Lang::get('charts.default_title', ['x' => $x, 'y' => $y]));
?>
<h1><?= $e($title) ?></h1>
<p class="text-break"><?= $e(Lang::get('charts.intro', ['name' => $dataset['title'], 'number' => $dataset['version_number']])) ?></p>
<?php if (!empty($dataset['profile']['combined'])): ?>
    <p><?= $e(Lang::get('cleaning.all_sheets', ['count' => $dataset['profile']['combined']])) ?></p>
<?php elseif (count($dataset['sheets']) > 1): ?>
    <p><?= $e(Lang::get('charts.one_sheet')) ?></p>
<?php endif; ?>
<?php if ($advice !== null): ?>
    <p class="text-break"><strong><?= $e(Lang::get('charts.recommended', ['type' => Lang::get('charts.type.' . $advice['type'])])) ?></strong>
        <?= $e(Lang::get('charts.reason.' . $advice['reason'], ['x' => $x, 'y' => $y])) ?></p>
<?php endif; ?>
<form class="card" method="post" action="<?= $url ?>/charts" data-chart-form data-max="<?= Chart::MAX_SERIES ?>">
    <input type="hidden" name="_token" value="<?= $e(Security::csrfToken()) ?>">
    <input type="hidden" name="version" value="<?= (int) $dataset['version_id'] ?>">
    <div class="mb-3">
        <label class="mb-1" for="chartType"><?= $e(Lang::get('charts.type')) ?></label>
        <select class="form-select" id="chartType" name="type">
            <?php foreach (Chart::TYPES as $type): ?>
                <option value="<?= $type ?>"<?= $type === ($advice['type'] ?? '') ? ' selected' : '' ?>><?= $e(Lang::get("charts.type.$type") . ' — ' . Lang::get("charts.help.$type")) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="mb-3" data-chart-x>
        <label class="mb-1" for="chartX"><?= $e(Lang::get('charts.x')) ?></label>
        <select class="form-select" id="chartX" name="x">
            <?php foreach ($columns as $column): ?>
                <option value="<?= $column['index'] ?>"<?= $isNumber($column) ? ' data-number' : '' ?><?= $column['index'] === ($advice['x'] ?? null) ? ' selected' : '' ?>><?= $e($name($column)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <fieldset class="mb-3">
        <legend class="fs-6 mb-1"><?= $e(Lang::get('charts.y')) ?></legend>
        <p class="mb-1"><?= $e(Lang::get('charts.y_help', ['max' => Chart::MAX_SERIES])) ?></p>
        <?php foreach (array_filter($columns, $isNumber) as $column): ?>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="chartY<?= $column['index'] ?>" name="y[]" value="<?= $column['index'] ?>"<?= $column['index'] === ($advice['y'] ?? null) ? ' checked' : '' ?>>
                <label class="form-check-label text-break" for="chartY<?= $column['index'] ?>"><?= $e($name($column)) ?></label>
            </div>
        <?php endforeach; ?>
    </fieldset>
    <div class="mb-3" data-chart-aggregate>
        <label class="mb-1" for="chartAggregate"><?= $e(Lang::get('charts.aggregate')) ?></label>
        <select class="form-select" id="chartAggregate" name="aggregate">
            <?php foreach (Chart::AGGREGATES as $aggregate): ?>
                <option value="<?= $aggregate ?>"><?= $e(Lang::get("charts.aggregate.$aggregate")) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="mb-3">
        <label class="mb-1" for="chartTitle"><?= $e(Lang::get('charts.name')) ?></label>
        <input class="w-100" id="chartTitle" name="title" maxlength="<?= Chart::TITLE_LENGTH ?>" value="<?= $e(mb_substr($suggested, 0, Chart::TITLE_LENGTH)) ?>" autocomplete="off" required>
    </div>
    <div class="form-actions">
        <a class="btn btn-outline-secondary" href="<?= $url ?>"><?= $e(Lang::get('charts.cancel')) ?></a>
        <button type="submit"><?= $e(Lang::get('charts.create')) ?></button>
    </div>
</form>
