<?php
// ======= ERROR DISPLAY =======
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ======= HEADERS =======
header("Access-Control-Allow-Origin: https://kkblossomschool.org");
header("Vary: Origin");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json");

// ✅ HANDLE PREFLIGHT (VERY IMPORTANT FIX)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// ======= DB CONNECTION =======
// $conn = new mysqli("103.211.216.130", "kkbloicw", "@kshaY@47", "kkbloicw_kkblossomswebsite");
// $conn = new mysqli("localhost:3307", "root", "", "kkblossomswebsite");

// if ($conn->connect_error) {
//     die(json_encode([
//         "status" => "error",
//         "message" => "DB Connection failed"
//     ]));
// }

//✅ DATABASE (make sure name is correct)
$conn = new mysqli("103.211.216.130", "kkbloicw", "@kshaY@47", "kkbloicw_kkblossomswebsite");
if ($conn->connect_error) {
    die(json_encode([
        "status" => "error",
        "message" => "DB Connection failed"
    ]));
}
// ======= ACTION =======
// ======= ACTION ROUTING =======
$action = isset($_GET['action']) ? $_GET['action'] : '';

switch ($action) {

    // ================= GET IMAGES =================
    case "getImages":

    $category = isset($_GET['category']) ? trim($_GET['category']) : '';

    if (!empty($category)) {

        $stmt = $conn->prepare("SELECT * FROM images WHERE category = ? ORDER BY id DESC");
        $stmt->bind_param("s", $category);
        $stmt->execute();

        $res = $stmt->get_result();

    } else {

        $res = $conn->query("SELECT * FROM images ORDER BY id DESC");

    }

    if (!$res) {
        echo json_encode([
            "success" => false,
            "message" => $conn->error
        ]);
        exit;
    }

    $data = [];

    while ($row = $res->fetch_assoc()) {
        $data[] = $row;
    }

    echo json_encode([
        "success" => true,
        "data" => $data
    ]);
    exit;
    // ================= DELETE IMAGE =================
    case "deleteImage":
        $id = $_GET['id'] ?? null;

        if ($id) {
            // 1. Get the filename first so we can delete the physical file
            $stmt = $conn->prepare("SELECT image FROM images WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($row = $result->fetch_assoc()) {
                $filePath = "uploads/" . $row['image'];
                if (file_exists($filePath)) {
                    unlink($filePath); // Deletes the actual file
                }

                // 2. Delete the database record
                $delStmt = $conn->prepare("DELETE FROM images WHERE id = ?");
                $delStmt->bind_param("i", $id);
                if ($delStmt->execute()) {
                    echo json_encode(["status" => "deleted"]);
                } else {
                    echo json_encode(["status" => "error", "message" => $conn->error]);
                }
            } else {
                echo json_encode(["status" => "error", "message" => "Image not found"]);
            }
        }
        exit;

    // ================= MULTIPLE IMAGES UPLOAD =================
    case "uploadMultipleImages":
        error_reporting(E_ALL);
        ini_set('display_errors', 0);

        try {
            if (!isset($_FILES['images'])) {
                throw new Exception("No files were sent.");
            }

            $caption = $_POST['caption'] ?? '';
            $uploadDir = "uploads/";
            $uploadedCount = 0;

            if (!file_exists($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            // Prepare the statement once for efficiency
            $stmt = $conn->prepare("INSERT INTO recent_uploads (image, caption) VALUES (?, ?)");
            if (!$stmt) throw new Exception("Prepare failed: " . $conn->error);

            // Loop through each file in the array
            foreach ($_FILES['images']['name'] as $key => $name) {
                if ($_FILES['images']['error'][$key] === UPLOAD_ERR_OK) {
                    $tmpName = $_FILES['images']['tmp_name'][$key];
                    $newName = time() . "_" . $key . "_" . basename($name);
                    
                    if (move_uploaded_file($tmpName, $uploadDir . $newName)) {
                        $stmt->bind_param("ss", $newName, $caption);
                        if ($stmt->execute()) {
                            $uploadedCount++;
                        }
                    }
                }
            }

            if ($uploadedCount > 0) {
                echo json_encode(["status" => "success", "message" => "$uploadedCount images uploaded."]);
            } else {
                throw new Exception("No images were successfully uploaded.");
            }

        } catch (Exception $e) {
            echo json_encode(["status" => "error", "message" => $e->getMessage()]);
        }
        exit;

    // ================= SINGLE IMAGE UPLOAD (Combined Logic) =================
    case "uploadImage":
        error_reporting(E_ALL);
        ini_set('display_errors', 0);

        try {
            if (!isset($_FILES['image'])) throw new Exception("No file sent.");

            $file = $_FILES['image'];
            $imageName = time() . '_' . basename($file['name']);
            $category = $_POST['category'] ?? '';
            $caption = $_POST['caption'] ?? '';

            // Separate processing paths if category is passed vs general upload
            if (!empty($category)) {
                $uploadDir = "uploads/";
                if (move_uploaded_file($file['tmp_name'], $uploadDir . $imageName)) {
                    $stmt = $conn->prepare("INSERT INTO images (image, category) VALUES (?, ?)");
                    $stmt->bind_param("ss", $imageName, $category);
                    
                    if ($stmt->execute()) {
                        echo json_encode(["status" => "success"]);
                    } else {
                        throw new Exception("DB Error: " . $stmt->error);
                    }
                } else {
                    throw new Exception("Failed to move file.");
                }
            } else {
                $folder = __DIR__ . "/uploads/";
                if (!file_exists($folder)) {
                    mkdir($folder, 0777, true);
                }

                if (!move_uploaded_file($file['tmp_name'], $folder . $imageName)) {
                    echo json_encode(["error" => "Upload failed"]);
                    exit;
                }

                $stmt = $conn->prepare("INSERT INTO recent_uploads (image, caption, created_at) VALUES (?, ?, NOW())");
                if (!$stmt) {
                    echo json_encode(["error" => $conn->error]);
                    exit;
                }

                $stmt->bind_param("ss", $imageName, $caption);
                if ($stmt->execute()) {
                    echo json_encode(["status" => "success"]);
                } else {
                    echo json_encode(["error" => $conn->error]);
                }
            }
        } catch (Exception $e) {
            echo json_encode(["status" => "error", "message" => $e->getMessage()]);
        }
        exit;

    // ================= UPDATE CATEGORY =================
    case "updateImage":
        $id = $_GET['id'];
        $data = json_decode(file_get_contents("php://input"), true);
        $category = $data['category'];

        $stmt = $conn->prepare("UPDATE images SET category=? WHERE id=?");
        $stmt->bind_param("si", $category, $id);
        $stmt->execute();

        echo json_encode(["status" => "updated"]);
        exit;

    // ================= GET RECENT UPLOADS =================
    case "getRecentUploads":
        $conn->set_charset("utf8mb4");
        if (ob_get_length()) ob_end_clean();

        $data = [];
        $res = $conn->query("SELECT id, image, caption, created_at FROM recent_uploads ORDER BY id DESC LIMIT 10");

        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $data[] = array_map(function($value) {
                    return is_string($value) ? mb_convert_encoding($value, 'UTF-8', 'UTF-8') : $value;
                }, $row);
            }
        }

        header('Content-Type: application/json; charset=utf-8');
        $jsonOutput = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_NUMERIC_CHECK);

        if ($jsonOutput === false) {
            echo json_encode(["error" => "Still failing: " . json_last_error_msg()]);
        } else {
            echo $jsonOutput;
        }
        exit;

    // ================= DELETE RECENT UPLOADS =================
    case "deleteImageUploads":
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json');

        if (!isset($_GET['id']) || empty($_GET['id'])) {
            echo json_encode(["status" => "error", "message" => "No ID provided"]);
            exit;
        }

        $id = intval($_GET['id']);
        $stmt = $conn->prepare("SELECT image FROM recent_uploads WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();

        if ($row) {
            $fileName = $row['image'];
            $filePath = "uploads/" . $fileName;

            if (!empty($fileName) && file_exists($filePath)) {
                unlink($filePath);
            }

            $delStmt = $conn->prepare("DELETE FROM recent_uploads WHERE id = ?");
            $delStmt->bind_param("i", $id);
            
            if ($delStmt->execute()) {
                echo json_encode(["status" => "deleted"]);
            } else {
                echo json_encode(["status" => "error", "message" => "Database deletion failed"]);
            }
            $delStmt->close();
        } else {
            echo json_encode(["status" => "error", "message" => "Record not found"]);
        }
        $stmt->close();
        exit;

    // ================= GET FACULTY =================
    case "getFaculty":
        $query = "SELECT * FROM faculty ORDER BY id ASC";
        $result = mysqli_query($conn, $query);
        $data = [];

        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $data[] = $row;
            }
            echo json_encode($data);
        } else {
            echo json_encode(["status" => "error", "message" => "Failed to fetch faculty"]);
        }
        exit;

    // ================= ADD FACULTY =================
    case "addFaculty":
        $name = mysqli_real_escape_string($conn, $_POST['name']);
        $role = mysqli_real_escape_string($conn, $_POST['role']);
        $type = mysqli_real_escape_string($conn, $_POST['type']);
        $qualification = mysqli_real_escape_string($conn, $_POST['qualification']);
        $subject = mysqli_real_escape_string($conn, $_POST['subject']);
        $description = mysqli_real_escape_string($conn, $_POST['description']);

        $uploadDir = "uploads/FacultyImages/";
        $extension = pathinfo($_FILES["image"]["name"], PATHINFO_EXTENSION);
        $image = time() . "_" . preg_replace("/[^A-Za-z0-9]/", "_", $name) . "." . $extension;
        $tmp = $_FILES["image"]["tmp_name"];

        if (!move_uploaded_file($tmp, $uploadDir . $image)) {
            echo json_encode(["status" => "error", "message" => "Image upload failed"]);
            exit;
        }

        $query = "INSERT INTO faculty (name, role, type, image, qualification, subject, description) 
                  VALUES ('$name', '$role', '$type', '$image', '$qualification', '$subject', '$description')";

        if (mysqli_query($conn, $query)) {
            echo json_encode(["status" => "success"]);
        } else {
            echo json_encode(["status" => "error", "message" => mysqli_error($conn)]);
        }
        exit;

    // ================= DELETE FACULTY =================
    case "deleteFaculty":
        $id = intval($_GET['id']);
        $query = "DELETE FROM faculty WHERE id = $id";

        if (mysqli_query($conn, $query)) {
            echo json_encode(["status" => "deleted"]);
        } else {
            echo json_encode(["status" => "error"]);
        }
        exit;

    // ================= UPDATE FACULTY =================
    case "updateFaculty":
        $id = intval($_GET['id']);
        $name = $_POST['name'] ?? '';
        $role = $_POST['role'] ?? '';
        $qualification = $_POST['qualification'] ?? '';
        $subject = $_POST['subject'] ?? '';
        $description = $_POST['description'] ?? '';
        $type = $_POST['type'] ?? 'teaching';

        $oldQuery = mysqli_query($conn, "SELECT image FROM faculty WHERE id=$id");
        if (!$oldQuery || mysqli_num_rows($oldQuery) == 0) {
            echo json_encode(["status" => "error", "message" => "Faculty not found"]);
            exit;
        }

        $oldData = mysqli_fetch_assoc($oldQuery);
        $imageName = $oldData['image'];

        if (isset($_FILES['image']) && $_FILES['image']['name'] != '') {
            $newImageName = time() . "_" . basename($_FILES['image']['name']);
            $uploadPath = "uploads/FacultyImages/" . $newImageName;

            if (move_uploaded_file($_FILES['image']['tmp_name'], $uploadPath)) {
                $oldImagePath = "uploads/FacultyImages/" . $oldData['image'];
                if (!empty($oldData['image']) && file_exists($oldImagePath)) {
                    unlink($oldImagePath);
                }
                $imageName = $newImageName;
            }
        }

        $stmt = $conn->prepare("UPDATE faculty SET name=?, role=?, qualification=?, subject=?, description=?, type=?, image=? WHERE id=?");
        $stmt->bind_param("sssssssi", $name, $role, $qualification, $subject, $description, $type, $imageName, $id);

        if ($stmt->execute()) {
            echo json_encode(["status" => "updated"]);
        } else {
            echo json_encode(["status" => "error", "message" => $stmt->error]);
        }
        exit;

    // ================= UPLOAD VIDEO =================
    // ================= UPLOAD VIDEO =================
case "uploadVideo":
    try {

        // Check whether video file was received
        if (!isset($_FILES['video'])) {
            throw new Exception("No video file received.");
        }

        $video = $_FILES['video'];

        // Check PHP upload errors
        if ($video['error'] !== UPLOAD_ERR_OK) {

            $uploadErrors = [
                UPLOAD_ERR_INI_SIZE   => "Video exceeds the PHP upload limit.",
                UPLOAD_ERR_FORM_SIZE  => "Video exceeds the allowed form size.",
                UPLOAD_ERR_PARTIAL    => "Video was only partially uploaded.",
                UPLOAD_ERR_NO_FILE    => "Please select a video file.",
                UPLOAD_ERR_NO_TMP_DIR => "Temporary upload folder is missing.",
                UPLOAD_ERR_CANT_WRITE => "Server could not save the uploaded video.",
                UPLOAD_ERR_EXTENSION  => "A PHP extension stopped the upload."
            ];

            throw new Exception(
                $uploadErrors[$video['error']] ?? "Unknown video upload error."
            );
        }

        // Get video title
        $title = trim($_POST['title'] ?? '');

        if ($title === '') {
            throw new Exception("Please enter the video title.");
        }

        // Maximum file size: 100 MB
        if ($video['size'] > 100 * 1024 * 1024) {
            throw new Exception("Video size cannot exceed 100 MB.");
        }

        // Validate extension
        $extension = strtolower(
            pathinfo($video['name'], PATHINFO_EXTENSION)
        );

        $allowedExtensions = ['mp4', 'webm', 'mov'];

        if (!in_array($extension, $allowedExtensions, true)) {
            throw new Exception("Only MP4, WEBM and MOV videos are allowed.");
        }

        // Correct existing folder: uploads/video/
        $uploadDir = __DIR__ . "/uploads/video/";

        // Create folder if it does not exist
        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0777, true)) {
                throw new Exception("Unable to create uploads/video folder.");
            }
        }

        // Check folder permissions
        if (!is_writable($uploadDir)) {
            throw new Exception("Uploads/video folder is not writable.");
        }

        // Generate unique filename
        $newFileName = time() . "_" . bin2hex(random_bytes(5)) . "." . $extension;

        $targetPath = $uploadDir . $newFileName;

        // Move uploaded video into uploads/video/
        if (!move_uploaded_file($video['tmp_name'], $targetPath)) {
            throw new Exception("Failed to upload video to server folder.");
        }

        // Insert video details into database
        $stmt = $conn->prepare(
            "INSERT INTO videos (file, title) VALUES (?, ?)"
        );

        if (!$stmt) {
            @unlink($targetPath);
            throw new Exception("Database error: " . $conn->error);
        }

        $stmt->bind_param("ss", $newFileName, $title);

        if (!$stmt->execute()) {
            @unlink($targetPath);
            throw new Exception("Unable to save video details: " . $stmt->error);
        }

        $stmt->close();

        // Success response
        echo json_encode([
            "status" => "success",
            "message" => "Video uploaded successfully.",
            "file" => $newFileName,
            "title" => $title
        ]);

    } catch (Throwable $e) {

        http_response_code(400);

        echo json_encode([
            "status" => "error",
            "message" => $e->getMessage()
        ]);

    }

    exit;
    // ================= GET VIDEOS =================
    case "getVideos":
        $res = mysqli_query($conn, "SELECT * FROM videos ORDER BY id DESC");
        $data = [];
        while ($row = mysqli_fetch_assoc($res)) {
            $data[] = $row;
        }
        echo json_encode($data);
        exit;

    // ================= DELETE VIDEO =================
    // ================= DELETE VIDEO =================
case "deleteVideo":
    try {

        // Get and validate video ID
        $id = intval($_GET['id'] ?? 0);

        if ($id <= 0) {
            throw new Exception("Invalid video ID.");
        }

        // Fetch video filename from database
        $stmt = $conn->prepare(
            "SELECT file FROM videos WHERE id = ?"
        );

        if (!$stmt) {
            throw new Exception("Database query failed: " . $conn->error);
        }

        $stmt->bind_param("i", $id);
        $stmt->execute();

        $stmt->bind_result($fileName);

        $found = $stmt->fetch();

        $stmt->close();

        if (!$found) {
            throw new Exception("Video not found.");
        }

        // Get the correct physical video path
        $fileName = basename($fileName);

        $filePath = __DIR__ . "/uploads/video/" . $fileName;

        // Delete database record
        $deleteStmt = $conn->prepare(
            "DELETE FROM videos WHERE id = ?"
        );

        if (!$deleteStmt) {
            throw new Exception("Unable to prepare delete query.");
        }

        $deleteStmt->bind_param("i", $id);

        if (!$deleteStmt->execute()) {
            throw new Exception(
                "Database deletion failed: " . $deleteStmt->error
            );
        }

        $deleteStmt->close();

        // Delete physical video file
        $fileDeleted = true;

        if (is_file($filePath)) {
            $fileDeleted = unlink($filePath);
        }

        // Success response
        echo json_encode([
            "status" => "deleted",
            "message" => $fileDeleted
                ? "Video deleted successfully."
                : "Database record deleted, but the physical video file could not be deleted."
        ]);

    } catch (Throwable $e) {

        http_response_code(400);

        echo json_encode([
            "status" => "error",
            "message" => $e->getMessage()
        ]);

    }

    exit;

    // ================= GET SECOND SLIDER =================
    case "getSecondSlider":
        $query = "SELECT id, image, caption FROM second_slider ORDER BY id DESC";
        $result = mysqli_query($conn, $query);
        $data = [];

        while ($row = mysqli_fetch_assoc($result)) {
            $data[] = $row;
        }
        echo json_encode($data);
        exit;

    // ================= UPLOAD SECOND SLIDER =================
    case "uploadSecondSlider":
        if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(["status" => "error", "message" => "Image missing"]);
            exit;
        }

        $caption = $_POST['caption'] ?? "";
        $targetDir = "uploads/secondSlider/";
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0777, true);
        }

        $fileName = time() . "_" . basename($_FILES["image"]["name"]);
        $targetPath = $targetDir . $fileName;

        if (move_uploaded_file($_FILES["image"]["tmp_name"], $targetPath)) {
            $stmt = $conn->prepare("INSERT INTO second_slider (image, caption) VALUES (?, ?)");
            $stmt->bind_param("ss", $fileName, $caption);

            if ($stmt->execute()) {
                echo json_encode(["status" => "success"]);
            } else {
                echo json_encode(["status" => "error", "message" => "DB insert failed"]);
            }
        } else {
            echo json_encode(["status" => "error", "message" => "Upload failed"]);
        }
        exit;

    // ================= DELETE SECOND SLIDER =================
    case "deleteSecondSlider":
        $id = intval($_GET['id']);
        $result = $conn->query("SELECT image FROM second_slider WHERE id = $id");
        $row = $result->fetch_assoc();

        if ($row) {
            $filePath = "uploads/secondSlider/" . $row['image'];
            if (file_exists($filePath)) {
                unlink($filePath);
            }
            $conn->query("DELETE FROM second_slider WHERE id = $id");
            echo json_encode(["status" => "success"]);
        } else {
            echo json_encode(["status" => "error", "message" => "Not found"]);
        }
        exit;

    // ================= GET CELEBRATIONS =================
    case "getCelebrations":
        $query = "SELECT * FROM celebrations ORDER BY created_at DESC";
        $result = $conn->query($query);
        $celebrations = [];
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $celebrations[] = $row;
            }
        }
        echo json_encode($celebrations);
        exit;

    // ================= UPLOAD CELEBRATION =================
    case "uploadCelebration":
        if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(["status" => "error", "message" => "Image missing"]);
            exit;
        }

        $uploadDir = "uploads/AnnualDayImg/";
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

        $filename = time() . "_" . basename($_FILES['image']['name']);
        $targetFile = $uploadDir . $filename;

        if (move_uploaded_file($_FILES['image']['tmp_name'], $targetFile)) {
            $stmt = $conn->prepare("INSERT INTO celebrations (image) VALUES (?)");
            $stmt->bind_param("s", $filename);
            if ($stmt->execute()) {
                echo json_encode(["status" => "success"]);
            } else {
                echo json_encode(["status" => "error", "message" => "DB Insert Failed"]);
            }
            $stmt->close();
        } else {
            echo json_encode(["status" => "error", "message" => "Upload failed"]);
        }
        exit;

    // ================= DELETE CELEBRATION =================
    case "deleteCelebration":
        $id = intval($_GET['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(["status" => "error", "message" => "Invalid ID"]);
            exit;
        }

        $stmt = $conn->prepare("SELECT image FROM celebrations WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->bind_result($filename);
        $stmt->fetch();
        $stmt->close();

        $stmt = $conn->prepare("DELETE FROM celebrations WHERE id = ?");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            if ($filename && file_exists("uploads/AnnualDayImg/" . $filename)) {
                unlink("uploads/AnnualDayImg/" . $filename);
            }
            echo json_encode(["status" => "deleted"]);
        } else {
            echo json_encode(["status" => "error", "message" => "Delete failed"]);
        }
        $stmt->close();
        exit;

    // ================= GET HOME BANNER =================
    case "getHomeBanner":
        $result = mysqli_query($conn, "SELECT * FROM home_banner LIMIT 1");

        if (mysqli_num_rows($result) > 0) {
            $banner = mysqli_fetch_assoc($result);
            echo json_encode([
                "status" => "success",
                "banner" => $banner
            ]);
        } else {
            echo json_encode([
                "status" => "error",
                "message" => "No banner found"
            ]);
        }
        exit;

    // ================= UPDATE HOME BANNER =================
    case "updateHomeBanner":
        $id = intval($_GET['id']);
        $heading = $_POST['heading'] ?? "";
        $description = $_POST['description'] ?? "";

        $result = $conn->query("SELECT * FROM home_banner WHERE id=$id");
        if ($result->num_rows == 0) {
            echo json_encode(["status" => "error", "message" => "Banner not found"]);
            exit;
        }

        $banner = $result->fetch_assoc();
        $imageName = $banner['image'];

        if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
            if (file_exists("uploads/" . $banner['image'])) {
                unlink("uploads/" . $banner['image']);
            }
            $imageName = time() . "_" . basename($_FILES['image']['name']);
            move_uploaded_file($_FILES['image']['tmp_name'], "uploads/" . $imageName);
        }

        $stmt = $conn->prepare("UPDATE home_banner SET heading=?, description=?, image=? WHERE id=?");
        $stmt->bind_param("sssi", $heading, $description, $imageName, $id);

        if ($stmt->execute()) {
            echo json_encode(["status" => "updated"]);
        } else {
            echo json_encode(["status" => "error", "message" => $stmt->error]);
        }
        exit;

    // ================= SAVE HOME BANNER =================
    case "saveHomeBanner":
        $heading = $_POST['heading'] ?? "";
        $description = $_POST['description'] ?? "";

        $check = $conn->query("SELECT * FROM home_banner ORDER BY id DESC LIMIT 1");

        if ($check->num_rows > 0) {
            $banner = $check->fetch_assoc();
            $imageName = $banner['image'];

            if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
                if (!empty($banner['image']) && file_exists("uploads/" . $banner['image'])) {
                    unlink("uploads/" . $banner['image']);
                }

                $imageName = time() . "_" . basename($_FILES['image']['name']);
                if (!move_uploaded_file($_FILES['image']['tmp_name'], "uploads/" . $imageName)) {
                    echo json_encode(["status" => "error", "message" => "Image upload failed"]);
                    exit;
                }
            }

            $stmt = $conn->prepare("UPDATE home_banner SET heading=?, description=?, image=? WHERE id=?");
            $stmt->bind_param("sssi", $heading, $description, $imageName, $banner['id']);
            $stmt->execute();
        } else {
            if (!isset($_FILES['image']) || $_FILES['image']['error'] != 0) {
                echo json_encode(["status" => "error", "message" => "Image Required"]);
                exit;
            }

            $imageName = time() . "_" . basename($_FILES['image']['name']);
            if (!move_uploaded_file($_FILES['image']['tmp_name'], "uploads/" . $imageName)) {
                echo json_encode(["status" => "error", "message" => "Image upload failed"]);
                exit;
            }

            $stmt = $conn->prepare("INSERT INTO home_banner (heading, description, image) VALUES (?, ?, ?)");
            $stmt->bind_param("sss", $heading, $description, $imageName);
            $stmt->execute();
        }

        echo json_encode(["status" => "success"]);
        exit;

    // ================= DELETE HOME BANNER =================
    case "deleteHomeBanner":
        $result = $conn->query("SELECT * FROM home_banner ORDER BY id DESC LIMIT 1");

        if ($result->num_rows > 0) {
            $banner = $result->fetch_assoc();
            if (file_exists("uploads/" . $banner['image'])) {
                unlink("uploads/" . $banner['image']);
            }

            $conn->query("DELETE FROM home_banner WHERE id=" . $banner['id']);
            echo json_encode(["status" => "deleted"]);
        } else {
            echo json_encode(["status" => "error", "message" => "Banner not found"]);
        }
        exit;

    // ================= DEFAULT RESPONSE =================
    default:
        echo json_encode([]);
        exit;
}
?>