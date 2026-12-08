<?php
// ✅ CORS FIX (VERY IMPORTANT)
header("Access-Control-Allow-Origin: https://kkblossomschool.org");
header("Vary: Origin");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

// Handle preflight request
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

header("Content-Type: application/json");

// ✅ DATABASE (make sure name is correct)
//$conn = new mysqli("103.211.216.130", "kkbloicw", "@kshaY@47", "kkbloicw_kkblossomswebsite");
// $conn = new mysqli("localhost:3307", "root", "", "kkblossomswebsite");

// if ($conn->connect_error) {
//     die(json_encode([
//         "status" => "error",
//         "message" => "DB Connection failed"
//     ]));
// }
// ✅ DATABASE (make sure name is correct)
$conn = new mysqli("103.211.216.130", "kkbloicw", "@kshaY@47", "kkbloicw_kkblossomswebsite");
if ($conn->connect_error) {
    die(json_encode([
        "status" => "error",
        "message" => "DB Connection failed"
    ]));
}
// ✅ GET DATA (JSON + fallback)
$data = json_decode(file_get_contents("php://input"), true);

if ($data) {
    $email = $data['email'] ?? '';
    $password = $data['password'] ?? '';
} else {
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
}

// ✅ VALIDATION
if (empty($email) || empty($password)) {
    echo json_encode([
        "status" => "error",
        "message" => "All fields required"
    ]);
    exit;
}

// ✅ QUERY
$stmt = $conn->prepare("SELECT * FROM admins WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows === 1) {
    $admin = $result->fetch_assoc();

    if (password_verify($password, $admin['password'])) {
        echo json_encode([
            "status" => "success",
            "message" => "Login successful",
            "admin_id" => $admin['id']
        ]);
    } else {
        echo json_encode([
            "status" => "error",
            "message" => "Invalid password"
        ]);
    }
} else {
    echo json_encode([
        "status" => "error",
        "message" => "Admin not found"
    ]);
}
?>