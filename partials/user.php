<?php
$userId = (int)($_SESSION["user_id"] ?? 0);
$userName = "User";
$userRole = "user";
if ($userId > 0 && isset($conn) && $conn) {
  $stmt = $conn->prepare("SELECT name, role FROM users WHERE id = ? LIMIT 1");
  if ($stmt) { $stmt->bind_param("i", $userId); $stmt->execute(); $row = $stmt->get_result()->fetch_assoc(); if ($row) { $userName = $row["name"] ?? "User"; $userRole = strtolower($row["role"] ?? "user"); } $stmt->close(); }
}
?>