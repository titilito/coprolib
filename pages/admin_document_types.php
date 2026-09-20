<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

include(__DIR__.'/../header.php');
require_once __DIR__.'/../db.php';

// Gestion de l'ajout, de l'édition ou de la désactivation des types de documents
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // Ajouter un nouveau type de document
    if ($action === 'add_type') {
        $type_name = trim($_POST['type_name'] ?? '');
        if ($type_name !== '') {
            $stmt = $conn->prepare("INSERT INTO document_types (type_name) VALUES (?)");
            $stmt->bind_param('s', $type_name);
            $stmt->execute();
        }
    }

    // Modifier un type de document existant
    if ($action === 'edit_type') {
        $type_id = (int)($_POST['type_id'] ?? 0);
        $type_name = trim($_POST['type_name'] ?? '');
        if ($type_id > 0 && $type_name !== '') {
            $stmt = $conn->prepare("UPDATE document_types SET type_name = ? WHERE id = ?");
            $stmt->bind_param('si', $type_name, $type_id);
            $stmt->execute();
        }
    }

    // Désactiver un type de document
    if ($action === 'deactivate_type') {
        $type_id = (int)($_POST['type_id'] ?? 0);
        if ($type_id > 0) {
            $stmt = $conn->prepare("UPDATE document_types SET is_active = 0 WHERE id = ?");
            $stmt->bind_param('i', $type_id);
            $stmt->execute();
        }
    }

    // Ajouter une nouvelle métadonnée à un type de document
    if ($action === 'add_metadata') {
        $document_type_id = (int)($_POST['document_type_id'] ?? 0);
        $label = trim($_POST['label'] ?? '');
        $field_type = trim($_POST['field_type'] ?? '');
        $default_value = trim($_POST['default_value'] ?? '');
        $is_required = isset($_POST['is_required']) ? 1 : 0;
        if ($document_type_id > 0 && $label !== '' && $field_type !== '') {
            $stmt = $conn->prepare("INSERT INTO metadata_fields (document_type_id, label, field_type, default_value, is_required) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param('isssi', $document_type_id, $label, $field_type, $default_value, $is_required);
            $stmt->execute();
        }
    }

    // Ajouter une règle d'imputation
    if ($action === 'add_imputation_rule') {
        $keyword = trim($_POST['keyword'] ?? '');
        $apply_all = isset($_POST['apply_all']) ? 1 : 0;
        if ($keyword !== '') {
            $stmt = $conn->prepare("INSERT INTO document_imputation_rules (keyword, apply_all_apartments, is_active, created_at)
                                    VALUES (?, ?, 1, NOW())
                                    ON DUPLICATE KEY UPDATE apply_all_apartments = VALUES(apply_all_apartments), is_active = 1, updated_at = NOW()");
            $stmt->bind_param('si', $keyword, $apply_all);
            $stmt->execute();
        }
    }

    // Modifier une règle d'imputation
    if ($action === 'edit_imputation_rule') {
        $rule_id = (int)($_POST['rule_id'] ?? 0);
        $keyword = trim($_POST['keyword'] ?? '');
        $apply_all = isset($_POST['apply_all']) ? 1 : 0;
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        if ($rule_id > 0 && $keyword !== '') {
            $stmt = $conn->prepare("UPDATE document_imputation_rules SET keyword = ?, apply_all_apartments = ?, is_active = ?, updated_at = NOW() WHERE id = ?");
            $stmt->bind_param('siii', $keyword, $apply_all, $is_active, $rule_id);
            $stmt->execute();
        }
    }

    // Désactiver une règle d'imputation
    if ($action === 'deactivate_imputation_rule') {
        $rule_id = (int)($_POST['rule_id'] ?? 0);
        if ($rule_id > 0) {
            $stmt = $conn->prepare("UPDATE document_imputation_rules SET is_active = 0, updated_at = NOW() WHERE id = ?");
            $stmt->bind_param('i', $rule_id);
            $stmt->execute();
        }
    }
}

// Récupération des types de documents actifs et inactifs
$types_query = "SELECT * FROM document_types";
$types_result = $conn->query($types_query);
$document_types = $types_result->fetch_all(MYSQLI_ASSOC);

$rules_result = $conn->query("SELECT * FROM document_imputation_rules ORDER BY is_active DESC, keyword ASC");
$imputation_rules = $rules_result ? $rules_result->fetch_all(MYSQLI_ASSOC) : [];
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administration - Types de Documents</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container my-5">
        <h1>Gestion des Types de Documents</h1>

        <!-- Formulaire pour ajouter un nouveau type de document -->
        <h3>Ajouter un type de document</h3>
        <form method="POST">
            <input type="hidden" name="action" value="add_type">
            <div class="mb-3">
                <label for="type_name" class="form-label">Nom du type de document</label>
                <input type="text" class="form-control" id="type_name" name="type_name" required>
            </div>
            <button type="submit" class="btn btn-primary">Ajouter</button>
        </form>

        <hr>

        <!-- Règles d'imputation automatique -->
        <h3>Règles d’imputation automatique</h3>
        <p class="text-muted">Si le mot-clé est détecté dans l’émetteur OCR, l’imputation est cochée automatiquement (et tous les appartements si l’option est activée).</p>

        <form method="POST" class="mb-4">
            <input type="hidden" name="action" value="add_imputation_rule">
            <div class="row g-2 align-items-end">
                <div class="col-md-5">
                    <label for="keyword" class="form-label">Mot-clé à détecter</label>
                    <input type="text" class="form-control" id="keyword" name="keyword" placeholder="ex: Franciliane" required>
                </div>
                <div class="col-md-4">
                    <div class="form-check mt-4">
                        <input class="form-check-input" type="checkbox" id="apply_all" name="apply_all" checked>
                        <label class="form-check-label" for="apply_all">Imputer à tous les appartements</label>
                    </div>
                </div>
                <div class="col-md-3 text-end">
                    <button type="submit" class="btn btn-primary">Ajouter la règle</button>
                </div>
            </div>
        </form>

        <table class="table table-striped">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Mot-clé</th>
                    <th>Imputer tous</th>
                    <th>Statut</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($imputation_rules as $rule): ?>
                    <tr>
                        <td><?= htmlspecialchars($rule['id']); ?></td>
                        <td><?= htmlspecialchars($rule['keyword']); ?></td>
                        <td><?= !empty($rule['apply_all_apartments']) ? '<span class="badge bg-info text-dark">Oui</span>' : '<span class="badge bg-secondary">Non</span>' ?></td>
                        <td><?= !empty($rule['is_active']) ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Désactivée</span>' ?></td>
                        <td>
                            <button class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#editRuleModal<?= $rule['id']; ?>">Modifier</button>
                            <?php if (!empty($rule['is_active'])): ?>
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="action" value="deactivate_imputation_rule">
                                    <input type="hidden" name="rule_id" value="<?= $rule['id']; ?>">
                                    <button type="submit" class="btn btn-danger">Désactiver</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>

                    <!-- Modal édition règle -->
                    <div class="modal fade" id="editRuleModal<?= $rule['id']; ?>" tabindex="-1" aria-labelledby="editRuleLabel<?= $rule['id']; ?>" aria-hidden="true">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title" id="editRuleLabel<?= $rule['id']; ?>">Modifier la règle</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <form method="POST">
                                        <input type="hidden" name="action" value="edit_imputation_rule">
                                        <input type="hidden" name="rule_id" value="<?= $rule['id']; ?>">
                                        <div class="mb-3">
                                            <label for="keyword_<?= $rule['id']; ?>" class="form-label">Mot-clé</label>
                                            <input type="text" class="form-control" id="keyword_<?= $rule['id']; ?>" name="keyword" value="<?= htmlspecialchars($rule['keyword']); ?>" required>
                                        </div>
                                        <div class="form-check mb-3">
                                            <input class="form-check-input" type="checkbox" id="apply_all_<?= $rule['id']; ?>" name="apply_all" <?= !empty($rule['apply_all_apartments']) ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="apply_all_<?= $rule['id']; ?>">Imputer à tous les appartements</label>
                                        </div>
                                        <div class="form-check mb-3">
                                            <input class="form-check-input" type="checkbox" id="is_active_<?= $rule['id']; ?>" name="is_active" <?= !empty($rule['is_active']) ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="is_active_<?= $rule['id']; ?>">Règle active</label>
                                        </div>
                                        <button type="submit" class="btn btn-primary">Enregistrer</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </tbody>
        </table>

        <hr>

        <!-- Liste des types de documents créés -->
        <h3>Liste des types de documents</h3>
        <table class="table table-striped">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Nom du Type</th>
                    <th>Statut</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($document_types as $type): ?>
                    <tr>
                        <td><?= htmlspecialchars($type['id']); ?></td>
                        <td><?= htmlspecialchars($type['type_name']); ?></td>
                        <td>
                            <?= $type['is_active'] ? '<span class="badge bg-success">Actif</span>' : '<span class="badge bg-secondary">Désactivé</span>' ?>
                        </td>
                        <td>
                            <!-- Formulaire pour modifier le type de document -->
                            <button class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#editModal<?= $type['id']; ?>">Modifier</button>

                            <!-- Formulaire pour désactiver le type de document -->
                            <?php if ($type['is_active']): ?>
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="action" value="deactivate_type">
                                    <input type="hidden" name="type_id" value="<?= $type['id']; ?>">
                                    <button type="submit" class="btn btn-danger">Désactiver</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>

                    <!-- Modal de modification -->
                    <div class="modal fade" id="editModal<?= $type['id']; ?>" tabindex="-1" aria-labelledby="editModalLabel<?= $type['id']; ?>" aria-hidden="true">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title" id="editModalLabel<?= $type['id']; ?>">Modifier le type de document</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <form method="POST">
                                        <input type="hidden" name="action" value="edit_type">
                                        <input type="hidden" name="type_id" value="<?= $type['id']; ?>">
                                        <div class="mb-3">
                                            <label for="type_name_<?= $type['id']; ?>" class="form-label">Nom du type de document</label>
                                            <input type="text" class="form-control" id="type_name_<?= $type['id']; ?>" name="type_name" value="<?= htmlspecialchars($type['type_name']); ?>" required>
                                        </div>
                                        <button type="submit" class="btn btn-primary">Enregistrer les modifications</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </tbody>
        </table>

        <hr>

        <!-- Liste des types de documents actifs pour ajouter des métadonnées -->
        <h3>Ajouter des métadonnées à un type de document</h3>
        <?php foreach ($document_types as $type): ?>
            <?php if ($type['is_active']): ?>
                <div class="mb-4">
                    <h4><?= htmlspecialchars($type['type_name']) ?></h4>

                    <!-- Formulaire pour ajouter des métadonnées -->
                    <form method="POST">
                        <input type="hidden" name="action" value="add_metadata">
                        <input type="hidden" name="document_type_id" value="<?= htmlspecialchars($type['id']); ?>">
                        <div class="mb-3">
                            <label for="label" class="form-label">Libellé de la métadonnée</label>
                            <input type="text" class="form-control" id="label" name="label" required>
                        </div>
                        <div class="mb-3">
                            <label for="field_type" class="form-label">Type de métadonnée</label>
                            <select class="form-control" id="field_type" name="field_type" required>
                                <option value="string">Chaine de caractères</option>
                                <option value="number">Nombre</option>
                                <option value="date">Date</option>
                                <option value="datetime">Date et Heure</option>
                                <option value="reference">Référentiel</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="default_value" class="form-label">Valeur par défaut</label>
                            <input type="text" class="form-control" id="default_value" name="default_value">
                        </div>
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="is_required" name="is_required">
                            <label class="form-check-label" for="is_required">
                                Obligatoire
                            </label>
                        </div>
                        <button type="submit" class="btn btn-secondary">Ajouter Métadonnée</button>
                    </form>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>

    <!-- Bootstrap 5 JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
