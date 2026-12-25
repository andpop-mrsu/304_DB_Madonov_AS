<?php
require_once __DIR__ . '/../config/database.php';
header('Content-Type: application/json; charset=utf-8');
$serviceId=(int)($_GET['service_id']??0);
$stmt=db()->prepare("SELECT e.id,e.full_name FROM employees e JOIN employee_services es ON es.employee_id=e.id WHERE es.service_id=? AND e.position IN ('master','senior_master') AND e.dismissal_date IS NULL ORDER BY e.full_name");
$stmt->execute([$serviceId]);
echo json_encode($stmt->fetchAll(),JSON_UNESCAPED_UNICODE);
