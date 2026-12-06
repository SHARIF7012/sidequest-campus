<?php
require "config.php";

echo "Database connection successful!";
echo "<br>";
echo "Connected to SideQuest Campus database.";

$stmt = $pdo->query("SELECT * FROM categories");
$categories = $stmt->fetchAll();

echo "<h2>Event Categories</h2>";

foreach ($categories as $category) {
    echo htmlspecialchars($category["category_name"]) . "<br>";
}