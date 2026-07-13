<?php
require 'config.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
  $conn = new mysqli($servername, $username, $password, $dbname);
  $conn->set_charset("utf8mb4");
  echo "MySQL OK: ".$conn->host_info;
} catch (mysqli_sql_exception $e) {
  echo "MySQL ERROR: ".$e->getMessage();
}
