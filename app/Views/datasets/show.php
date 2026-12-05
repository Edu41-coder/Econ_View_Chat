<?php

use App\Core\Auth;
use App\Core\Lang;
use App\Core\Security;
use App\Models\Dataset;

$e = static fn (mixed $value): string => Security::escape($value);
$number = static fn (mixed $value): string => number_format((float) $value, 0, ',', '.');
$url = $e(Security::url('/datasets/' . $dataset['id']));
$token = '<input type="hidden" name="_token" value="' . $e(Security::csrfToken()) . '">';
?>
<div class="page-heading">
    <h1 class="text-break"><?= $e($dataset['title']) ?></h1>
    <a class="button" href="<?= $url ?>/download"><?= $e(Lang::get('datasets.download')) ?></a>
</div>
<?php if (!$owner): ?>
    <p class="text-break"><strong><?= $e(Lang::get('sharing.owner', ['name' => $dataset['owner_name']])) ?></strong> · <?= $e(Lang::get('sharing.level.' . $dataset['access'])) ?></p>
<?php endif; ?>
<section class="card mb-3">
    <p class="text-break"><strong><?= $e(Lang::get('datasets.file')) ?>:</strong> <?= $e($dataset['original_filename']) ?></p>
    <p><strong><?= $e(Lang::get('datasets.size')) ?>:</strong> <?= $number(max(1, ceil($dataset['size_bytes'] / 1024))) ?> KB</p>
    <p><strong><?= $e(Lang::get('datasets.rows')) ?>:</strong> <?= $number($dataset['row_count']) ?></p>
    <p><strong><?= $e(Lang::get('datasets.columns')) ?>:</strong> <?= $number($dataset['column_count']) ?></p>
    <?php if (count($dataset['sheets']) > 1): ?>
        <p class="text-break"><strong><?= $e(Lang::get('datasets.sheets')) ?>:</strong> <?= $e(implode(', ', array_column($dataset['sheets'], 'name'))) ?></p>
    <?php endif; ?>
    <p class="text-break"><strong><?= $e(Lang::get('datasets.headers')) ?>:</strong> <?= $e(implode(', ', $dataset['headers'])) ?></p>
    <?php if (($dataset['profile']['tables'] ?? 1) > 1): ?>
        <p class="text-break"><?= $e(Lang::get('datasets.table', ['name' => $dataset['profile']['table'], 'count' => $dataset['profile']['tables']])) ?></p>
    <?php endif; ?>
    <p><strong><?= $e(Lang::get('details.country')) ?>:</strong> <?= $e($dataset['country'] ?? Lang::get('details.no_country')) ?></p>
    <p><strong><?= $e(Lang::get('details.years')) ?>:</strong> <?= $e(Dataset::yearsText($dataset)) ?></p>
    <p><strong><?= $e(Lang::get('details.source')) ?>:</strong> <?= $e($dataset['source_code'] === Dataset::NO_SOURCE ? Lang::get('details.no_source') : $dataset['source']) ?></p>
    <?php if ($dataset['source_reference'] !== null): ?>
        <p class="text-break mb-0"><strong><?= $e(Lang::get('import.source_url')) ?>:</strong>
            <a href="<?= $e($dataset['source_reference']) ?>" target="_blank" rel="noopener noreferrer"><?= $e($dataset['source_reference']) ?></a></p>
    <?php endif; ?>
</section>
<?php if ($canEdit && Auth::hasPermission('datasets.process')): ?>
    <section class="card mb-3">
        <h2 class="mb-2"><?= $e(Lang::get('cleaning.title')) ?></h2>
        <?php if (!empty($dataset['profile']['combined'])): ?>
            <p><?= $e(Lang::get('cleaning.all_sheets', ['count' => $dataset['profile']['combined']])) ?></p>
        <?php elseif (count($dataset['sheets']) > 1): ?>
            <p><?= $e(Lang::get('cleaning.one_sheet')) ?></p>
        <?php endif; ?>
        <?php if ($pendingCleaning !== null): ?>
            <p><a href="<?= $e(Security::url('/cleaning/' . $pendingCleaning)) ?>"><?= $e(Lang::get('cleaning.resume')) ?></a></p>
        <?php endif; ?>
        <form method="post" action="<?= $url ?>/clean">
            <?= $token ?>
            <label class="mb-1" for="threshold"><?= $e(Lang::get('cleaning.threshold')) ?></label>
            <div class="d-flex flex-wrap gap-2">
                <input id="threshold" type="number" name="threshold" min="1" max="99" value="50" required>
                <button type="submit"><?= $e(Lang::get('cleaning.analyze')) ?></button>
            </div>
        </form>
    </section>
<?php endif; ?>
<?php if (Auth::hasPermission('datasets.process') && ($canEdit || $charts !== [])): ?>
    <section class="card mb-3">
        <h2 class="mb-2"><?= $e(Lang::get('charts.title')) ?></h2>
        <?php if ($canEdit): ?>
            <p><a class="button" href="<?= $url ?>/charts/new"><?= $e(Lang::get('charts.new')) ?></a></p>
        <?php endif; ?>
        <?php foreach ($charts as $chart): $chartUrl = $e(Security::url('/charts/' . $chart['id'])); ?>
            <figure class="chart-figure">
                <img class="img-fluid" src="<?= $chartUrl ?>/image" alt="<?= $e(Lang::get('charts.alt', ['title' => $chart['title'], 'type' => Lang::get('charts.type.' . $chart['chart_type'])])) ?>" loading="lazy">
                <figcaption class="d-flex flex-wrap gap-3 align-items-center">
                    <span class="text-break"><strong><?= $e($chart['title']) ?></strong> · <?= $e(Lang::get('versions.name', ['number' => $chart['version_number']])) ?></span>
                    <a href="<?= $chartUrl ?>/image?download=1"><?= $e(Lang::get('datasets.download')) ?></a>
                    <?php if ($chart['can_delete']): ?>
                    <form class="inline-form" method="post" action="<?= $chartUrl ?>" data-confirm="<?= $e(Lang::get('charts.confirm', ['title' => $chart['title']])) ?>"
                          data-confirm-title="<?= $e(Lang::get('charts.delete')) ?>" data-confirm-accept="<?= $e(Lang::get('charts.delete')) ?>">
                        <?= $token ?>
                        <input type="hidden" name="_method" value="DELETE">
                        <button class="link-button" type="submit"><?= $e(Lang::get('charts.delete')) ?></button>
                    </form>
                    <?php endif; ?>
                </figcaption>
                <?php if (($chart['configuration']['skipped'] ?? 0) > 0): ?>
                    <p class="mb-0"><?= $e(Lang::get('charts.skipped', ['count' => $number($chart['configuration']['skipped'])])) ?></p>
                <?php endif; ?>
            </figure>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
<?php if ($documents !== [] || $owner): ?>
    <section class="card mb-3">
        <h2 class="mb-2"><?= $e(Lang::get('documents.title')) ?></h2>
        <?php if ($owner): ?>
            <p<?= $documents === [] ? ' class="mb-0"' : '' ?>><?= $e(Lang::get('documents.link_help')) ?></p>
        <?php endif; ?>
        <?php if ($documents !== []): ?>
            <ul class="document-list mb-0">
                <?php foreach ($documents as $item): ?>
                    <li>
                        <span class="nav-icon icon-document" aria-hidden="true"></span>
                        <a class="text-break" href="<?= $e(Security::url('/documents/' . $item['id'])) ?>"><?= $e($item['title']) ?></a>
                        <span class="chat-muted"> · <?= $e(Lang::get('documents.kind.' . $item['format_code'])) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php if ($chat !== null) { require __DIR__ . '/chat.php'; } ?>
<?php if (count($versions) > 1): ?>
    <section class="card mb-3">
        <h2 class="mb-2"><?= $e(Lang::get('versions.title')) ?></h2>
        <div class="table-wrap">
            <table data-table>
                <thead>
                    <tr><th><?= $e(Lang::get('table.version')) ?></th><th><?= $e(Lang::get('table.contents')) ?></th><th data-sort="false"><?= $e(Lang::get('table.actions')) ?></th><th data-sort="false"><?= $e(Lang::get('table.status')) ?></th></tr>
                </thead>
                <tbody>
                    <?php foreach ($versions as $version): $versionUrl = $url . '/versions/' . (int) $version['id']; ?>
                        <tr>
                            <td><?= $e(Lang::get('versions.name', ['number' => $version['version_number']])) ?> · <?= $e(Lang::get('versions.stage.' . $version['stage'])) ?></td>
                            <td><?= $e(Lang::get('versions.size', ['rows' => $number($version['row_count']), 'columns' => $number($version['column_count'])])) ?></td>
                            <td><a href="<?= $versionUrl ?>"><?= $e(Lang::get('datasets.download')) ?></a></td>
                            <td>
                                <?php if ((int) $version['id'] === (int) $dataset['version_id']): ?>
                                    <strong><?= $e(Lang::get('versions.current')) ?></strong>
                                <?php elseif ($canEdit): ?>
                                    <form class="inline-form" method="post" action="<?= $versionUrl ?>">
                                        <?= $token ?>
                                        <button class="link-button" type="submit"><?= $e(Lang::get('versions.use')) ?></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
<?php if ($owner): ?>
<section class="card mb-3">
    <h2 class="mb-2"><?= $e(Lang::get('details.title')) ?></h2>
    <p><?= $e(Lang::get('details.help')) ?></p>
    <form method="post" action="<?= $url ?>/details">
        <?= $token ?>
        <div class="row g-3">
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="mb-1" for="detailsCountry"><?= $e(Lang::get('details.country')) ?></label>
                <select class="form-select" id="detailsCountry" name="country">
                    <option value=""><?= $e(Lang::get('details.no_country')) ?></option>
                    <?php foreach ($countries as $code => $country): ?>
                        <option value="<?= $e($code) ?>"<?= $code === $dataset['country_code'] ? ' selected' : '' ?>><?= $e($country['name_es']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="mb-1" for="detailsSource"><?= $e(Lang::get('details.source')) ?></label>
                <select class="form-select" id="detailsSource" name="source">
                    <?php foreach ($sources as $code => $source): ?>
                        <option value="<?= $e($code) ?>"<?= $code === $dataset['source_code'] ? ' selected' : '' ?>><?= $e($code === Dataset::NO_SOURCE ? Lang::get('details.no_source') : $source['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php foreach (['year_from', 'year_to'] as $field): ?>
                <div class="col-6 col-lg-3">
                    <label class="mb-1" for="<?= $field ?>"><?= $e(Lang::get("details.$field")) ?></label>
                    <input class="w-100" id="<?= $field ?>" type="number" name="<?= $field ?>" min="<?= Dataset::MIN_YEAR ?>" max="<?= Dataset::MAX_YEAR ?>" value="<?= $e($dataset[$field] ?? '') ?>">
                </div>
            <?php endforeach; ?>
        </div>
        <div class="form-actions mt-3"><button type="submit"><?= $e(Lang::get('details.save')) ?></button></div>
    </form>
</section>
<?php if (Auth::hasPermission('datasets.share')): ?>
    <section class="card mb-3">
        <h2 class="mb-2"><?= $e(Lang::get('sharing.title')) ?></h2>
        <p><?= $e(Lang::get('sharing.help')) ?></p>
        <form class="mb-3" method="post" action="<?= $url ?>/shares">
            <?= $token ?>
            <?php $fieldId = 'share'; require dirname(__DIR__) . '/partials/person-fields.php'; ?>
        </form>
        <?php if ($shares !== []): ?>
            <div class="table-wrap">
                <table data-table>
                    <thead>
                        <tr><th><?= $e(Lang::get('table.person')) ?></th><th><?= $e(Lang::get('table.permission')) ?></th><th data-sort="false"><?= $e(Lang::get('table.actions')) ?></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($shares as $share): ?>
                            <tr>
                                <td class="text-break"><?= $e($share['name']) ?> (<?= $e($share['email']) ?>)</td>
                                <td><?= $e(Lang::get('sharing.permission.' . $share['permission'])) ?></td>
                                <td>
                                    <form class="inline-form" method="post" action="<?= $url ?>/shares/<?= (int) $share['user_id'] ?>" data-confirm="<?= $e(Lang::get('sharing.remove_confirm', ['name' => $share['name']])) ?>"
                                          data-confirm-title="<?= $e(Lang::get('sharing.remove')) ?>" data-confirm-accept="<?= $e(Lang::get('sharing.remove')) ?>">
                                        <?= $token ?>
                                        <input type="hidden" name="_method" value="DELETE">
                                        <button class="link-button danger" type="submit"><?= $e(Lang::get('sharing.remove')) ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php if (Auth::hasPermission('projects.manage')): ?>
    <section class="card mb-3">
        <h2 class="mb-2"><?= $e(Lang::get('projects.one')) ?></h2>
        <form method="post" action="<?= $url ?>/project">
            <?= $token ?>
            <label class="mb-1" for="datasetProject"><?= $e(Lang::get('projects.choose')) ?></label>
            <div class="d-flex flex-wrap gap-2">
                <select class="form-select flex-grow-1 w-auto" id="datasetProject" name="project">
                    <option value=""><?= $e(Lang::get('projects.none')) ?></option>
                    <?php if ($project !== null && !in_array($project['id'], array_column($projects, 'id'), true)) { $projects[] = $project; } ?>
                    <?php foreach ($projects as $item): ?>
                        <option value="<?= $item['id'] ?>"<?= $item['id'] === $dataset['project_id'] ? ' selected' : '' ?>><?= $e($item['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit"><?= $e(Lang::get('projects.save')) ?></button>
            </div>
        </form>
    </section>
<?php endif; ?>
<section class="card mb-3">
    <form method="post" action="<?= $url ?>">
        <?= $token ?>
        <input type="hidden" name="_method" value="PUT">
        <label class="mb-1" for="datasetTitle"><?= $e(Lang::get('folders.name')) ?></label>
        <div class="d-flex flex-wrap gap-2">
            <input class="flex-grow-1" id="datasetTitle" name="title" maxlength="<?= Dataset::TITLE_LENGTH ?>"
                   value="<?= $e($dataset['title']) ?>" autocomplete="off" required>
            <button type="submit"><?= $e(Lang::get('folders.rename')) ?></button>
        </div>
    </form>
</section>
<section class="card mb-3">
    <form method="post" action="<?= $url ?>/move">
        <?= $token ?>
        <label class="mb-1" for="datasetTarget"><?= $e(Lang::get('folders.target')) ?></label>
        <div class="d-flex flex-wrap gap-2">
            <select class="form-select flex-grow-1 w-auto" id="datasetTarget" name="target">
                <option value=""><?= $e(Lang::get('folders.title')) ?></option>
                <?php foreach ($targets as $target): ?>
                    <option value="<?= $target['id'] ?>"<?= $target['id'] === $dataset['folder_id'] ? ' selected' : '' ?>><?= str_repeat('&nbsp;&nbsp;&nbsp;', $target['depth']) . $e($target['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit"><?= $e(Lang::get('folders.move')) ?></button>
        </div>
    </form>
</section>
<section class="card mb-3">
    <form method="post" action="<?= $url ?>"
          data-confirm-title="<?= \App\Core\Security::escape(\App\Core\Lang::get('trash.move')) ?>" data-confirm-accept="<?= \App\Core\Security::escape(\App\Core\Lang::get('trash.move')) ?>" data-confirm="<?= $e(Lang::get('datasets.confirm', ['name' => $dataset['title']])) ?>">
        <?= $token ?>
        <input type="hidden" name="_method" value="DELETE">
        <p><?= $e(Lang::get('datasets.delete_help')) ?></p>
        <button class="btn btn-danger" type="submit"><?= $e(Lang::get('datasets.delete')) ?></button>
    </form>
</section>
<?php endif; ?>
