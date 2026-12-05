<?php
/**
 * Un documento en solo lectura. Nada de su contenido se ejecuta: el texto se escapa, el Markdown llega ya convertido
 * en HTML seguro (App\Services\Markdown) y, de un cuaderno de Jupyter, solo se muestran las salidas de texto y las
 * imágenes PNG o JPEG.
 */

use App\Core\Auth;
use App\Core\Lang;
use App\Core\Security;
use App\Models\Document;

$e = static fn (mixed $value): string => Security::escape($value);
$url = $e(Security::url('/documents/' . $document['id']));
$token = '<input type="hidden" name="_token" value="' . $e(Security::csrfToken()) . '">';
$format = $document['format_code'];
?>
<div class="page-heading">
    <h1 class="text-break"><?= $e($document['title']) ?></h1>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($format === 'pdf'): ?>
            <a class="button" href="<?= $url ?>/view" target="_blank" rel="noopener"><?= $e(Lang::get('documents.open')) ?></a>
        <?php endif; ?>
        <a class="button" href="<?= $url ?>/download"><?= $e(Lang::get('datasets.download')) ?></a>
    </div>
</div>
<?php if (!$owner): ?>
    <p class="text-break"><strong><?= $e(Lang::get('sharing.owner', ['name' => $document['owner_name']])) ?></strong> · <?= $e(Lang::get('sharing.level.1')) ?></p>
<?php endif; ?>
<section class="card mb-3">
    <p class="text-break"><strong><?= $e(Lang::get('datasets.file')) ?>:</strong> <?= $e($document['original_filename']) ?></p>
    <p><strong><?= $e(Lang::get('table.type')) ?>:</strong> <?= $e(Lang::get('documents.kind.' . $format)) ?></p>
    <p<?= $dataset === null && $project === null ? ' class="mb-0"' : '' ?>><strong><?= $e(Lang::get('datasets.size')) ?>:</strong> <?= number_format(max(1, ceil($document['size_bytes'] / 1024)), 0, ',', '.') ?> KB</p>
    <?php if ($dataset !== null): ?>
        <p class="text-break<?= $project === null ? ' mb-0' : '' ?>"><strong><?= $e(Lang::get('documents.dataset')) ?>:</strong>
            <a href="<?= $e(Security::url('/datasets/' . $dataset['id'])) ?>"><?= $e($dataset['title']) ?></a></p>
    <?php endif; ?>
    <?php if ($project !== null): ?>
        <p class="text-break mb-0"><strong><?= $e(Lang::get('projects.one')) ?>:</strong>
            <a href="<?= $e(Security::url('/projects/' . $project['id'])) ?>"><?= $e($project['name']) ?></a></p>
    <?php endif; ?>
</section>

<section class="card mb-3">
    <h2 class="mb-2"><?= $e(Lang::get('documents.content')) ?></h2>
    <?php if ($format === 'pdf'): ?>
        <p class="mb-0"><?= $e(Lang::get('documents.pdf_help')) ?></p>
    <?php elseif ($text !== null): ?>
        <p class="chat-muted"><?= $e(Lang::get($format === 'py' ? 'documents.code_help' : 'documents.text_help')) ?></p>
        <?php if (isset($text['html'])): ?>
            <div class="markdown-body document-markdown"><?= $text['html'] ?></div>
            <details class="document-source">
                <summary><?= $e(Lang::get('documents.markdown_source')) ?></summary>
                <pre class="document-text"><?= $e($text['text']) ?></pre>
            </details>
        <?php else: ?>
            <pre class="document-text"><?= $e($text['text']) ?></pre>
        <?php endif; ?>
        <?php if ($text['truncated']): ?>
            <p class="mb-0"><?= $e(Lang::get('documents.truncated')) ?></p>
        <?php endif; ?>
    <?php elseif ($notebook !== null): ?>
        <p class="chat-muted"><?= $e(Lang::get('documents.notebook_help')) ?><?= $notebook['language'] !== '' ? ' ' . $e(Lang::get('documents.language', ['language' => $notebook['language']])) : '' ?></p>
        <?php if ($notebook['cells'] === []): ?>
            <p class="mb-0"><?= $e(Lang::get('documents.notebook_empty')) ?></p>
        <?php endif; ?>
        <?php foreach ($notebook['cells'] as $cell): ?>
            <div class="notebook-cell notebook-<?= $e($cell['type']) ?>">
                <p class="notebook-label"><?= $e($cell['type'] === 'code'
                    ? Lang::get('documents.cell_code', ['number' => $cell['number'] ?? ' '])
                    : Lang::get('documents.cell_' . $cell['type'])) ?></p>
                <?php if (trim($cell['source']) === ''): ?>
                <?php elseif (isset($cell['html'])): ?>
                    <div class="markdown-body notebook-text"><?= $cell['html'] ?></div>
                <?php else: ?>
                    <pre class="document-text"><?= $e($cell['source']) ?></pre>
                <?php endif; ?>
                <?php foreach ($cell['outputs'] as $output): ?>
                    <?php if ($output['kind'] === 'image'): ?>
                        <img class="img-fluid notebook-image" src="<?= $url ?>/images/<?= (int) $cell['index'] ?>/<?= (int) $output['output'] ?>"
                             alt="<?= $e(Lang::get('documents.image_alt')) ?>" loading="lazy">
                    <?php elseif ($output['kind'] === 'omitted'): ?>
                        <p class="notebook-omitted"><?= $e(Lang::get('documents.omitted')) ?></p>
                    <?php else: ?>
                        <pre class="notebook-output<?= $output['kind'] === 'error' ? ' notebook-error' : '' ?>"><?= $e($output['text']) ?></pre>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
        <?php if ($notebook['truncated']): ?>
            <p class="mb-0"><?= $e(Lang::get('documents.truncated')) ?></p>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?php if ($owner): ?>
    <section class="card mb-3">
        <h2 class="mb-2"><?= $e(Lang::get('documents.dataset')) ?></h2>
        <p><?= $e(Lang::get('documents.dataset_help')) ?></p>
        <form method="post" action="<?= $url ?>/dataset">
            <?= $token ?>
            <label class="visually-hidden" for="documentDataset"><?= $e(Lang::get('documents.dataset')) ?></label>
            <div class="d-flex flex-wrap gap-2">
                <select class="form-select flex-grow-1 w-auto" id="documentDataset" name="dataset">
                    <option value=""><?= $e(Lang::get('documents.no_dataset')) ?></option>
                    <?php foreach ($datasets as $item): ?>
                        <option value="<?= $item['id'] ?>"<?= $item['id'] === $document['dataset_id'] ? ' selected' : '' ?>><?= $e($item['title']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit"><?= $e(Lang::get('projects.save')) ?></button>
            </div>
        </form>
    </section>
    <?php if (Auth::hasPermission('datasets.share')): ?>
        <section class="card mb-3">
            <h2 class="mb-2"><?= $e(Lang::get('sharing.title')) ?></h2>
            <p><?= $e(Lang::get('documents.sharing_help')) ?></p>
            <form class="mb-3" method="post" action="<?= $url ?>/shares">
                <?= $token ?>
                <?php $fieldId = 'share'; $withPermission = false; require dirname(__DIR__) . '/partials/person-fields.php'; ?>
            </form>
            <?php if ($shares !== []): ?>
                <div class="table-wrap">
                    <table data-table>
                        <thead>
                            <tr><th><?= $e(Lang::get('table.person')) ?></th><th data-sort="false"><?= $e(Lang::get('table.actions')) ?></th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($shares as $share): ?>
                                <tr>
                                    <td class="text-break"><?= $e($share['name']) ?> (<?= $e($share['email']) ?>)</td>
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
                <label class="mb-1" for="documentProject"><?= $e(Lang::get('documents.project_help')) ?></label>
                <div class="d-flex flex-wrap gap-2">
                    <select class="form-select flex-grow-1 w-auto" id="documentProject" name="project">
                        <option value=""><?= $e(Lang::get('projects.none')) ?></option>
                        <?php if ($project !== null && !in_array($project['id'], array_column($projects, 'id'), true)) { $projects[] = $project; } ?>
                        <?php foreach ($projects as $item): ?>
                            <option value="<?= $item['id'] ?>"<?= $item['id'] === $document['project_id'] ? ' selected' : '' ?>><?= $e($item['name']) ?></option>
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
            <label class="mb-1" for="documentTitle"><?= $e(Lang::get('folders.name')) ?></label>
            <div class="d-flex flex-wrap gap-2">
                <input class="flex-grow-1" id="documentTitle" name="title" maxlength="<?= Document::TITLE_LENGTH ?>"
                       value="<?= $e($document['title']) ?>" autocomplete="off" required>
                <button type="submit"><?= $e(Lang::get('folders.rename')) ?></button>
            </div>
        </form>
    </section>
    <section class="card mb-3">
        <form method="post" action="<?= $url ?>/move">
            <?= $token ?>
            <label class="mb-1" for="documentTarget"><?= $e(Lang::get('folders.target')) ?></label>
            <div class="d-flex flex-wrap gap-2">
                <select class="form-select flex-grow-1 w-auto" id="documentTarget" name="target">
                    <option value=""><?= $e(Lang::get('folders.title')) ?></option>
                    <?php foreach ($targets as $target): ?>
                        <option value="<?= $target['id'] ?>"<?= $target['id'] === $document['folder_id'] ? ' selected' : '' ?>><?= str_repeat('&nbsp;&nbsp;&nbsp;', $target['depth']) . $e($target['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit"><?= $e(Lang::get('folders.move')) ?></button>
            </div>
        </form>
    </section>
    <section class="card mb-3">
        <form method="post" action="<?= $url ?>"
              data-confirm-title="<?= $e(Lang::get('trash.move')) ?>" data-confirm-accept="<?= $e(Lang::get('trash.move')) ?>" data-confirm="<?= $e(Lang::get('datasets.confirm', ['name' => $document['title']])) ?>">
            <?= $token ?>
            <input type="hidden" name="_method" value="DELETE">
            <p><?= $e(Lang::get('documents.delete_help')) ?></p>
            <button class="btn btn-danger" type="submit"><?= $e(Lang::get('documents.delete')) ?></button>
        </form>
    </section>
<?php endif; ?>
