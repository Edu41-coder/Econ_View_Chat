<?php

use App\Core\Auth;
use App\Core\Config;
use App\Core\Lang;
use App\Core\Security;
use App\Models\Folder;

$link = static fn (?int $id): string => Security::escape(Security::url('/folders' . ($id === null ? '' : "/$id")));

$pick = static fn (string $list, int $id, string $name): string => '<td class="select-cell"><input class="form-check-input" type="checkbox" form="zipForm" name="'
    . $list . '[]" value="' . $id . '" data-zip-item aria-label="' . Security::escape(Lang::get('zip.select_one', ['name' => $name])) . '"></td>';

$branch = static function (?int $parentId) use (&$branch, $folders, $folderId, $link): void {
    $items = Folder::children($folders, $parentId);
    if ($items === []) {
        return;
    }
    echo '<ul>';
    foreach ($items as $item) {
        echo '<li><a data-drop="' . $item['id'] . '" href="' . $link($item['id']) . '"' . ($item['id'] === $folderId ? ' aria-current="page"' : '') . '>'
            . '<span class="nav-icon icon-folder" aria-hidden="true"></span> ' . Security::escape($item['name']) . '</a>';
        $branch($item['id']);
        echo '</li>';
    }
    echo '</ul>';
};
?>
<div class="page-heading">
    <h1><?= Security::escape($title) ?></h1>
    <div class="d-flex flex-wrap gap-2 align-items-center">
        <?php if ($children !== [] || $datasets !== [] || $documents !== []): ?>
            <form class="zip-form" id="zipForm" method="get" action="<?= $link($folderId) ?>/zip">
                <label class="form-check mb-0">
                    <input class="form-check-input" type="checkbox" name="versions" value="1">
                    <span class="form-check-label"><?= Security::escape(Lang::get('zip.all_versions')) ?></span>
                </label>
                <button type="submit" title="<?= Security::escape(Lang::get('zip.help')) ?>" data-zip-label="<?= Security::escape(Lang::get('zip.download')) ?>"
                        data-zip-help="<?= Security::escape(Lang::get('zip.help')) ?>" data-zip-selected="<?= Security::escape(Lang::get('zip.download_selected')) ?>"
                        data-zip-selected-help="<?= Security::escape(Lang::get('zip.selected_help')) ?>"><?= Security::escape(Lang::get('zip.download')) ?></button>
            </form>
        <?php endif; ?>
        <?php if ($folderId !== null): ?>
            <a class="button" href="<?= $link($folderId) ?>/edit"><?= Security::escape(Lang::get('folders.options')) ?></a>
        <?php endif; ?>
    </div>
</div>
<div class="row g-3" id="explorer">
    <div class="col-12 col-lg-3">
        <nav class="card folder-tree" aria-label="<?= Security::escape(Lang::get('folders.tree')) ?>">
            <a data-drop="" href="<?= $link(null) ?>"<?= $folderId === null ? ' aria-current="page"' : '' ?>><?= Security::escape(Lang::get('folders.title')) ?></a>
            <?php $branch(null); ?>
            <?php if (Auth::hasPermission('datasets.manage')): ?>
                <a class="mt-3" href="<?= Security::escape(Security::url('/trash')) ?>"><?= Security::escape(Lang::get('trash.title')) ?></a>
            <?php endif; ?>
        </nav>
    </div>
    <div class="col-12 col-lg-9">
        <form class="card mb-3" method="post" action="<?= $link(null) ?>">
            <input type="hidden" name="_token" value="<?= Security::escape(Security::csrfToken()) ?>">
            <input type="hidden" name="parent" value="<?= Security::escape($folderId ?? '') ?>">
            <label class="mb-1" for="folderName"><?= Security::escape(Lang::get('folders.new')) ?></label>
            <div class="d-flex flex-wrap gap-2">
                <input class="flex-grow-1" id="folderName" name="name" maxlength="<?= Folder::NAME_LENGTH ?>" autocomplete="off" required>
                <button type="submit"><?= Security::escape(Lang::get('folders.create')) ?></button>
            </div>
        </form>
        <?php if (Auth::hasPermission('datasets.manage')):
            $megabytes = (int) Config::get('app.max_upload_mb');
            $maxTotal = max(1, (int) floor(ini_parse_quantity((string) ini_get('post_max_size')) / 1048576) - 1);
            $maxCount = (int) ini_get('max_file_uploads');
            ?>
            <form class="card mb-3" id="uploadForm" method="post" enctype="multipart/form-data"
                  action="<?= Security::escape(Security::url('/datasets/upload')) ?>" data-max-file="<?= $megabytes * 1048576 ?>"
                  data-max-total="<?= $maxTotal * 1048576 ?>" data-max-count="<?= $maxCount ?>">
                <input type="hidden" name="_token" value="<?= Security::escape(Security::csrfToken()) ?>">
                <input type="hidden" name="folder" value="<?= Security::escape($folderId ?? '') ?>">
                <label class="mb-1" for="uploadFiles"><?= Security::escape(Lang::get('import.title')) ?></label>
                <small class="mb-2"><?= Security::escape(Lang::get('import.help', ['max' => $megabytes, 'documents' => \App\Services\DocumentImporter::maxMb()])) ?></small>
                <input class="mb-2" id="uploadFiles" type="file" name="files[]" accept="<?= Security::escape('.' . implode(',.', [...\App\Services\FileInspector::FORMATS, ...array_keys(\App\Models\Document::FORMATS), 'zip'])) ?>" multiple required>
                <label class="mb-1" for="sourceUrl"><?= Security::escape(Lang::get('import.source_url') . ' ' . Lang::get('import.optional')) ?></label>
                <div class="d-flex flex-wrap gap-2">
                    <input class="flex-grow-1" id="sourceUrl" type="url" name="source_url" maxlength="1000">
                    <button type="submit"><?= Security::escape(Lang::get('import.submit')) ?></button>
                </div>
                <p class="field-error mt-2 mb-0" id="uploadWarning" role="alert" hidden><?= Security::escape(Lang::get('import.warning', ['count' => $maxCount, 'max' => $megabytes, 'total' => $maxTotal])) ?></p>
            </form>
            <form id="moveForm" method="post" hidden>
                <input type="hidden" name="_token" value="<?= Security::escape(Security::csrfToken()) ?>">
                <input type="hidden" name="target">
                <input type="hidden" name="from" value="<?= Security::escape($folderId ?? '') ?>">
            </form>
        <?php endif; ?>
        <div class="table-wrap">
            <?php if ($children === [] && $datasets === [] && $documents === []): ?>
                <p class="p-3 mb-0"><?= Security::escape(Lang::get('folders.empty')) ?></p>
            <?php else: ?>
                <table data-table>
                    <thead>
                        <tr><th class="select-cell" data-sort="false"><input class="form-check-input" type="checkbox" data-zip-all aria-label="<?= Security::escape(Lang::get('zip.select_all')) ?>"></th><th><?= Security::escape(Lang::get('table.name')) ?></th><th data-sort="group"><?= Security::escape(Lang::get('table.type')) ?></th><th><?= Security::escape(Lang::get('table.visibility')) ?></th><th data-sort="false"><?= Security::escape(Lang::get('table.actions')) ?></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($children as $child): ?>
                            <tr draggable="true" data-sort-group="0" data-drop="<?= $child['id'] ?>" data-move="<?= $link($child['id']) ?>/move">
                                <?= $pick('folders', $child['id'], $child['name']) ?>
                                <td class="text-break">
                                    <span class="nav-icon icon-folder" aria-hidden="true"></span>
                                    <a href="<?= $link($child['id']) ?>"><?= Security::escape($child['name']) ?></a>
                                </td>
                                <td><?= Security::escape(Lang::get('folders.kind')) ?></td>
                                <td><span class="data-label data-label-private"><?= Security::escape(Lang::get('folders.label.private')) ?></span></td>
                                <td>
                                    <a href="<?= $link($child['id']) ?>/edit" aria-label="<?= Security::escape(Lang::get('folders.options_of', ['name' => $child['name']])) ?>"><?= Security::escape(Lang::get('folders.options')) ?></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php foreach ($datasets as $dataset): ?>
                            <?php $datasetUrl = Security::escape(Security::url('/datasets/' . $dataset['id'])); ?>
                            <tr draggable="true" data-sort-group="1" data-move="<?= $datasetUrl ?>/move">
                                <?= $pick('datasets', $dataset['id'], $dataset['title']) ?>
                                <td class="text-break">
                                    <span class="nav-icon icon-file" aria-hidden="true"></span>
                                    <a href="<?= $datasetUrl ?>"><?= Security::escape($dataset['title']) ?></a>
                                </td>
                                <td><?= Security::escape(Lang::get('folders.dataset')) ?></td>
                                <td>
                                    <?php foreach (array_keys(array_filter([
                                        'private' => !$dataset['is_shared'] && !$dataset['in_project'],
                                        'shared' => $dataset['is_shared'],
                                        'project' => $dataset['in_project'],
                                    ])) as $label): ?>
                                        <span class="data-label data-label-<?= $label ?>"><?= Security::escape(Lang::get("folders.label.$label")) ?></span>
                                    <?php endforeach; ?>
                                </td>
                                <td>
                                    <form class="inline-form" method="post" action="<?= $datasetUrl ?>"
                                          data-confirm-title="<?= \App\Core\Security::escape(\App\Core\Lang::get('trash.move')) ?>" data-confirm-accept="<?= \App\Core\Security::escape(\App\Core\Lang::get('trash.move')) ?>" data-confirm="<?= Security::escape(Lang::get('datasets.confirm', ['name' => $dataset['title']])) ?>">
                                        <input type="hidden" name="_token" value="<?= Security::escape(Security::csrfToken()) ?>">
                                        <input type="hidden" name="_method" value="DELETE">
                                        <button class="link-button danger" type="submit" aria-label="<?= Security::escape(Lang::get('datasets.delete_of', ['name' => $dataset['title']])) ?>"><?= Security::escape(Lang::get('datasets.delete_short')) ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php foreach ($documents as $document): ?>
                            <?php $documentUrl = Security::escape(Security::url('/documents/' . $document['id'])); ?>
                            <tr draggable="true" data-sort-group="2" data-move="<?= $documentUrl ?>/move">
                                <?= $pick('documents', $document['id'], $document['title']) ?>
                                <td class="text-break">
                                    <span class="nav-icon icon-document" aria-hidden="true"></span>
                                    <a href="<?= $documentUrl ?>"><?= Security::escape($document['title']) ?></a>
                                </td>
                                <td><?= Security::escape(Lang::get('documents.kind.' . $document['format_code'])) ?></td>
                                <td>
                                    <?php foreach (array_keys(array_filter([
                                        'private' => !$document['is_shared'] && !$document['in_project'] && !$document['via_dataset'],
                                        'shared' => $document['is_shared'],
                                        'project' => $document['in_project'],
                                        'dataset' => $document['via_dataset'],
                                    ])) as $label): ?>
                                        <span class="data-label data-label-<?= $label ?>"><?= Security::escape(Lang::get("folders.label.$label")) ?></span>
                                    <?php endforeach; ?>
                                </td>
                                <td>
                                    <form class="inline-form" method="post" action="<?= $documentUrl ?>"
                                          data-confirm-title="<?= Security::escape(Lang::get('trash.move')) ?>" data-confirm-accept="<?= Security::escape(Lang::get('trash.move')) ?>" data-confirm="<?= Security::escape(Lang::get('datasets.confirm', ['name' => $document['title']])) ?>">
                                        <input type="hidden" name="_token" value="<?= Security::escape(Security::csrfToken()) ?>">
                                        <input type="hidden" name="_method" value="DELETE">
                                        <button class="link-button danger" type="submit" aria-label="<?= Security::escape(Lang::get('datasets.delete_of', ['name' => $document['title']])) ?>"><?= Security::escape(Lang::get('datasets.delete_short')) ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>
