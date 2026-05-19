<?php
require_once '../config/database.php';
require_once '../auth/auth_check.php';

requireLogin();

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $item_name          = sanitize($_POST['item_name']);
    $description        = sanitize($_POST['description']);
    $category           = sanitize($_POST['category']);
    $item_type          = sanitize($_POST['item_type']);
    $date_lost_or_found = sanitize($_POST['date_lost_or_found']);
    $location           = sanitize($_POST['location']);

    if (empty($item_name) || empty($description) || empty($category) || empty($item_type) || empty($date_lost_or_found) || empty($location)) {
        $error = "All fields are required!";
    } else {
        $image_path = '';

        if (isset($_FILES['image']) && $_FILES['image']['size'] > 0) {
            $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $max_size      = 5 * 1024 * 1024;
            if (!in_array($_FILES['image']['type'], $allowed_types)) {
                $error = "Invalid image type. Only JPG, PNG, GIF, WEBP are allowed!";
            } elseif ($_FILES['image']['size'] > $max_size) {
                $error = "Image size must not exceed 5MB!";
            } else {
                $upload_dir = '../uploads/';
                if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
                $ext      = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
                $filename = 'item_' . $_SESSION['user_id'] . '_' . time() . '.' . $ext;
                if (move_uploaded_file($_FILES['image']['tmp_name'], $upload_dir . $filename)) {
                    $image_path = '/uploads/' . $filename;
                } else {
                    $error = "Error uploading image!";
                }
            }
        }

        if (!$error) {
            $user_id        = $_SESSION['user_id'];
            $date_submitted = date('Y-m-d');
            $insert_query   = "INSERT INTO items
                (user_id, item_name, description, category, item_type, date_submitted, date_lost_or_found, location, image_path, status)
                VALUES
                ('$user_id','$item_name','$description','$category','$item_type','$date_submitted','$date_lost_or_found','$location','$image_path','pending')";
            if ($conn->query($insert_query)) {
                $item_id = $conn->insert_id;
                $success = "Item reported successfully! Awaiting admin approval.";
                logActivity($user_id, 'Item Reported', $item_id, "$item_type item: $item_name");
                sendNotification($user_id, 'item_reported', "Your $item_type report has been submitted and is pending approval.", $item_id);
                $_POST = [];
            } else {
                $error = "Error submitting report: " . $conn->error;
            }
        }
    }
}

// ══════════════════════════════════════════
//  FETCH CATEGORIES DYNAMICALLY FROM DB
// ══════════════════════════════════════════
$categories = [];
try {
    $cat_result = $conn->query("SELECT id, name FROM categories ORDER BY name ASC");
    if ($cat_result) {
        while ($row = $cat_result->fetch_assoc()) {
            $categories[] = $row;
        }
    }
} catch (Exception $e) {
    error_log("Category fetch error: " . $e->getMessage());
}

$url_type = isset($_GET['type']) && in_array($_GET['type'], ['lost','found']) ? $_GET['type'] : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Report Item — iBaLikPH</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
:root{--bg:#0f172a;--bg2:#1a2847;--card:#1e293b;--accent:#0ea5e9;--accent2:#14b8a6;--text:#cbd5e1;--muted:#94a3b8;--border:#334155;--red:#ef4444;--green:#10b981;}
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box;}
body{background:var(--bg);color:var(--text);font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;min-height:100vh;}

.report-wrapper{min-height:calc(100vh - 72px);display:flex;align-items:flex-start;justify-content:center;padding:40px 20px;}
.form-container{background:var(--card);border:1px solid var(--border);border-radius:20px;padding:40px 44px;width:100%;max-width:660px;box-shadow:0 24px 64px rgba(0,0,0,.45);}

/* header */
.form-header{margin-bottom:28px;text-align:center;}
.form-header .icon-wrap{width:54px;height:54px;border-radius:14px;background:linear-gradient(135deg,var(--accent),var(--accent2));display:inline-flex;align-items:center;justify-content:center;font-size:22px;color:#fff;margin-bottom:12px;box-shadow:0 8px 24px rgba(14,165,233,.3);}
.form-header h2{font-size:21px;font-weight:700;color:#fff;margin-bottom:4px;}
.form-header p{font-size:13px;color:var(--muted);}

.form-label{display:block;font-size:11px;font-weight:700;letter-spacing:.7px;text-transform:uppercase;color:var(--accent);margin-bottom:7px;}
.form-control,.form-select{width:100%;background:rgba(255,255,255,.04);border:1px solid var(--border);border-radius:10px;color:var(--text);font-size:14px;padding:11px 14px;transition:border-color .2s,box-shadow .2s,background .2s;outline:none;-webkit-appearance:none;}
.form-control::placeholder{color:var(--muted);}
.form-control:focus,.form-select:focus{border-color:var(--accent);background:rgba(14,165,233,.05);box-shadow:0 0 0 3px rgba(14,165,233,.14);color:#fff;}
textarea.form-control{resize:vertical;min-height:100px;}
.form-group{margin-bottom:18px;}

/* Select arrow */
.select-wrap{position:relative;}
.select-wrap::after{content:'\f078';font-family:'Font Awesome 6 Free';font-weight:900;position:absolute;right:14px;top:50%;transform:translateY(-50%);color:var(--muted);font-size:11px;pointer-events:none;}
.select-wrap .form-select{padding-right:36px;}
.form-select option{background:#1e293b;color:var(--text);}

/* No categories notice */
.no-cat-notice{display:flex;align-items:center;gap:8px;padding:11px 14px;background:rgba(245,158,11,.08);border:1px solid rgba(245,158,11,.25);border-radius:10px;color:#fcd34d;font-size:13px;}
.no-cat-notice i{flex-shrink:0;font-size:14px;}

/* type toggle */
.type-toggle{display:grid;grid-template-columns:1fr 1fr;gap:10px;}
.type-toggle input[type="radio"]{display:none;}
.type-toggle label{display:flex;align-items:center;justify-content:center;gap:8px;padding:11px;border-radius:10px;border:1.5px solid var(--border);font-size:14px;font-weight:600;cursor:pointer;transition:all .2s;color:var(--muted);background:rgba(255,255,255,.02);}
#type_lost:checked+label{border-color:var(--red);background:rgba(239,68,68,.12);color:#fca5a5;box-shadow:0 0 0 2px rgba(239,68,68,.18);}
#type_found:checked+label{border-color:var(--green);background:rgba(16,185,129,.12);color:#6ee7b7;box-shadow:0 0 0 2px rgba(16,185,129,.18);}
.type-toggle label:hover{border-color:var(--accent);color:var(--text);}

.two-col{display:grid;grid-template-columns:1fr 1fr;gap:16px;}
@media(max-width:480px){.two-col{grid-template-columns:1fr;}.form-container{padding:28px 20px;}}
.form-divider{height:1px;background:var(--border);margin:22px 0;}

/* Image upload */
.img-section-label{font-size:11px;font-weight:700;letter-spacing:.7px;text-transform:uppercase;color:var(--accent);margin-bottom:10px;}
.file-input-wrap{position:relative;}
.file-input-wrap input[type="file"]{opacity:0;position:absolute;inset:0;cursor:pointer;z-index:2;}
.file-input-visual{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;padding:28px 14px;border:2px dashed var(--border);border-radius:12px;color:var(--muted);font-size:13px;transition:all .2s;cursor:pointer;text-align:center;}
.file-input-visual i{font-size:30px;color:var(--accent);opacity:.75;}
.file-input-wrap:hover .file-input-visual{border-color:var(--accent);background:rgba(14,165,233,.04);color:var(--accent);}
#filePreviewWrap{margin-top:12px;display:none;position:relative;}
#filePreview{width:100%;max-height:220px;object-fit:contain;border-radius:10px;border:1px solid var(--border);}
.remove-preview-btn{position:absolute;top:8px;right:8px;background:rgba(15,23,42,.85);border:1px solid var(--border);color:var(--muted);border-radius:6px;padding:5px 10px;font-size:12px;cursor:pointer;transition:all .2s;}
.remove-preview-btn:hover{color:var(--red);border-color:var(--red);}

/* Submit */
.btn-submit{width:100%;padding:14px;margin-top:8px;border:none;border-radius:10px;background:linear-gradient(135deg,var(--accent) 0%,var(--accent2) 100%);color:#fff;font-size:15px;font-weight:700;letter-spacing:.3px;cursor:pointer;transition:transform .2s,box-shadow .2s;display:flex;align-items:center;justify-content:center;gap:8px;box-shadow:0 4px 16px rgba(14,165,233,.35);}
.btn-submit:hover{transform:translateY(-2px);box-shadow:0 8px 28px rgba(14,165,233,.45);}
.btn-submit:active{transform:translateY(0);}
.btn-submit:disabled{opacity:.6;cursor:not-allowed;transform:none;}

/* Alerts */
.alert-custom{display:flex;align-items:flex-start;gap:10px;padding:14px 16px;border-radius:10px;font-size:14px;font-weight:500;margin-bottom:22px;animation:fadeIn .3s ease;}
.alert-custom.danger{background:rgba(239,68,68,.12);border:1px solid rgba(239,68,68,.3);color:#fca5a5;}
.alert-custom.success{background:rgba(16,185,129,.12);border:1px solid rgba(16,185,129,.3);color:#6ee7b7;}
.alert-custom i{margin-top:1px;flex-shrink:0;}

.back-link{display:inline-flex;align-items:center;gap:6px;color:var(--muted);text-decoration:none;font-size:13px;margin-bottom:18px;transition:color .2s;}
.back-link:hover{color:var(--accent);}
@keyframes fadeIn{from{opacity:0;transform:translateY(-6px)}to{opacity:1;transform:translateY(0)}}
</style>
</head>
<body>

<?php include '../includes/navbar.php'; ?>

<div class="report-wrapper">
<div class="form-container">

    <a href="/" class="back-link"><i class="fas fa-arrow-left"></i> Back to Home</a>

    <div class="form-header">
        <div class="icon-wrap"><i class="fas fa-clipboard-list"></i></div>
        <h2>Report an Item</h2>
        <p>Fill in the details below to report a lost or found item.</p>
    </div>

    <?php if ($error): ?>
    <div class="alert-custom danger"><i class="fas fa-exclamation-circle"></i><span><?php echo htmlspecialchars($error); ?></span></div>
    <?php endif; ?>
    <?php if ($success): ?>
    <div class="alert-custom success"><i class="fas fa-check-circle"></i><span><?php echo htmlspecialchars($success); ?></span></div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" id="reportForm" novalidate>

        <!-- ── Item Type ── -->
        <div class="form-group">
            <label class="form-label">Item Type *</label>
            <div class="type-toggle">
                <input type="radio" id="type_lost" name="item_type" value="lost"
                    <?php echo ($url_type==='lost'||(isset($_POST['item_type'])&&$_POST['item_type']==='lost'))?'checked':''; ?>>
                <label for="type_lost"><i class="fas fa-exclamation-circle" style="color:#ef4444;"></i> Lost Item</label>
                <input type="radio" id="type_found" name="item_type" value="found"
                    <?php echo ($url_type==='found'||(isset($_POST['item_type'])&&$_POST['item_type']==='found'))?'checked':''; ?>>
                <label for="type_found"><i class="fas fa-check-circle" style="color:#10b981;"></i> Found Item</label>
            </div>
        </div>

        <!-- ── Item Name ── -->
        <div class="form-group">
            <label for="item_name" class="form-label">Item Name *</label>
            <input type="text" class="form-control" id="item_name" name="item_name"
                placeholder="e.g., Silver Ring, Blue Backpack"
                value="<?php echo isset($_POST['item_name'])?htmlspecialchars($_POST['item_name']):''; ?>" required>
        </div>

        <!-- ══════════════════════════════════════════
             CATEGORY — now pulled live from the DB
             ══════════════════════════════════════════ -->
        <div class="form-group">
            <label for="category" class="form-label">Category *</label>

            <?php if (!empty($categories)): ?>
            <div class="select-wrap">
                <select class="form-select" id="category" name="category" required>
                    <option value="">— Select Category —</option>
                    <?php foreach ($categories as $cat):
                        $selected = (isset($_POST['category']) && $_POST['category'] === $cat['name']) ? 'selected' : '';
                    ?>
                    <option value="<?php echo htmlspecialchars($cat['name']); ?>" <?php echo $selected; ?>>
                        <?php echo htmlspecialchars($cat['name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php else: ?>
            <!-- Shown when admin has not added any categories yet -->
            <div class="no-cat-notice">
                <i class="fas fa-exclamation-triangle"></i>
                <span>No categories available yet. Please ask an admin to add categories before submitting a report.</span>
            </div>
            <input type="hidden" name="category" value="">
            <?php endif; ?>
        </div>

        <!-- ── Description ── -->
        <div class="form-group">
            <label for="description" class="form-label">Description *</label>
            <textarea class="form-control" id="description" name="description"
                placeholder="Describe color, size, brand, distinctive marks, serial number, etc." required><?php echo isset($_POST['description'])?htmlspecialchars($_POST['description']):''; ?></textarea>
        </div>

        <!-- ── Date + Location ── -->
        <div class="two-col">
            <div class="form-group">
                <label for="date_lost_or_found" class="form-label">Date Lost/Found *</label>
                <input type="date" class="form-control" id="date_lost_or_found" name="date_lost_or_found"
                    value="<?php echo isset($_POST['date_lost_or_found'])?htmlspecialchars($_POST['date_lost_or_found']):''; ?>" required>
            </div>
            <div class="form-group">
                <label for="location" class="form-label">Location *</label>
                <input type="text" class="form-control" id="location" name="location"
                    placeholder="Where was it lost/found?"
                    value="<?php echo isset($_POST['location'])?htmlspecialchars($_POST['location']):''; ?>" required>
            </div>
        </div>

        <div class="form-divider"></div>

        <!-- ── Image Upload ── -->
        <div class="form-group">
            <div class="img-section-label">
                Item Image
                <span style="font-size:11px;color:var(--muted);font-weight:400;text-transform:none;letter-spacing:0;">(Optional)</span>
            </div>
            <div class="file-input-wrap" id="fileInputWrap">
                <input type="file" id="image" name="image" accept="image/*" onchange="handleFileChange(this)">
                <div class="file-input-visual">
                    <i class="fas fa-cloud-upload-alt"></i>
                    <span>Click or drag & drop to upload</span>
                    <small style="font-size:11px;color:var(--muted);">JPG, PNG, GIF, WEBP · Max 5 MB</small>
                </div>
            </div>
            <div id="filePreviewWrap" style="display:none;">
                <img id="filePreview" src="" alt="preview">
                <button type="button" class="remove-preview-btn" onclick="clearFileUpload()">
                    <i class="fas fa-times"></i> Remove
                </button>
            </div>
        </div>

        <button type="submit" class="btn-submit" <?php echo empty($categories) ? 'disabled title="No categories available"' : ''; ?>>
            <i class="fas fa-paper-plane"></i> Submit Report
        </button>

    </form>
</div>
</div>

<?php include '../includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function handleFileChange(input) {
    const file = input.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = e => {
        document.getElementById('filePreview').src = e.target.result;
        document.getElementById('filePreviewWrap').style.display = 'block';
        document.getElementById('fileInputWrap').style.display = 'none';
    };
    reader.readAsDataURL(file);
}

function clearFileUpload() {
    const inp = document.getElementById('image');
    if (inp) inp.value = '';
    document.getElementById('filePreviewWrap').style.display = 'none';
    document.getElementById('fileInputWrap').style.display = 'block';
}
</script>
</body>
</html>