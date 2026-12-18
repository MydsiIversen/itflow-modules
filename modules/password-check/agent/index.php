<?php

/*
 * Password check - which saved passwords have leaked somewhere, or are short. Nothing is kept: the list is
 * made when you press the button, and gone when you leave the page.
 */

require_once $_SERVER['DOCUMENT_ROOT'] . '/config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/functions.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/check_login.php';

enforceUserPermission('module_credential');

$scope = 'FROM credentials LEFT JOIN clients ON client_id = credential_client_id WHERE credential_archived_at IS NULL AND client_archived_at IS NULL'
    . " AND COALESCE(credential_password, '') <> '' AND NOT " . credentialExternalSql() . clientScopeSql('credential_client_id');
$client_id = intval($_GET['client'] ?? 0);
$clients = mysqli_fetch_all(mysqli_query($mysqli, "SELECT client_id, client_name, COUNT(*) AS n $scope AND client_id IS NOT NULL GROUP BY client_id, client_name ORDER BY client_name"), MYSQLI_ASSOC);
$ids = array_column(mysqli_fetch_all(mysqli_query($mysqli, "SELECT credential_id $scope" . ($client_id ? " AND credential_client_id = $client_id" : '') . ' ORDER BY credential_id')), 0);

chdir($_SERVER['DOCUMENT_ROOT'] . '/agent');
require_once 'includes/inc_all.php';

?>
<h1 class="h3 mb-3">Password check</h1>
<?php if (vaultLocked()) { ?><?= vaultLockedAlertHtml() ?><?php } ?>

<div class="card card-dark mb-3">
    <div class="card-body">
        <p>Finds saved passwords that are in known data leaks, and ones with fewer than 12 characters. People who break in try leaked passwords first.</p>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <form method="get" action="/agent/custom/password-check/">
                <select class="form-select" name="client" aria-label="Whose passwords" onchange="this.form.submit()">
                    <option value="">All clients</option>
                    <?php foreach ($clients as $client) { ?><option value="<?= intval($client['client_id']) ?>" <?= $client_id === intval($client['client_id']) ? 'selected' : '' ?>><?= escapeHtml($client['client_name']) ?> (<?= intval($client['n']) ?>)</option><?php } ?>
                </select>
            </form>
            <button type="button" class="btn btn-primary" id="check" data-token="<?= $_SESSION['csrf_token'] ?>" data-ids="<?= implode(',', array_map('intval', $ids)) ?>" <?= $ids && !vaultLocked() ? '' : 'disabled' ?>>Check <?= count($ids) ?> <?= count($ids) === 1 ? 'password' : 'passwords' ?></button>
            <span id="said" role="status" class="text-body-secondary"><?= $ids ? '' : 'There are no saved passwords here.' ?></span>
        </div>
        <progress class="w-100 mt-2" id="progress" hidden></progress>
    </div>
</div>

<div class="card card-dark" id="found" hidden>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Credential</th><th>Client</th><th>Why</th></tr></thead>
            <tbody></tbody>
        </table>
    </div>
</div>

<details class="mt-3">
    <summary>How are the passwords kept safe?</summary>
    <p class="mt-2 mb-0">They never leave your server. ITFlow turns each password into a fingerprint and sends the first 5 of its 40 characters to <a href="https://haveibeenpwned.com/Passwords" target="_blank" rel="noopener">Have I Been Pwned</a>, a free service. It answers with
        hundreds of leaked fingerprints that start the same, and your server looks for a match. No password, name or client is sent, shown or written down. ITFlow's audit log notes that you ran the check.</p>
</details>
<script src="check.js?<?= filemtime(__DIR__ . '/check.js') ?>"></script>

<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php';
