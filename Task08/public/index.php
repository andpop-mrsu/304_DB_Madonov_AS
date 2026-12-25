<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
$pdo = db();
function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function go(string $url): never { header('Location: '.$url); exit; }
function weekdays(): array { return [1=>'Понедельник',2=>'Вторник',3=>'Среда',4=>'Четверг',5=>'Пятница',6=>'Суббота',7=>'Воскресенье']; }

$page = $_GET['page'] ?? 'masters';
$action = $_POST['action'] ?? '';
$error = '';
$success = $_GET['ok'] ?? '';

try {
    if ($action === 'save_master') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['full_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $position = $_POST['position'] ?? 'master';
        $services = array_map('intval', $_POST['services'] ?? []);
        if ($name === '' || $phone === '') throw new RuntimeException('Заполните ФИО и телефон.');
        if (!in_array($position, ['master','senior_master'], true)) throw new RuntimeException('Выберите корректную должность мастера.');
        $pdo->beginTransaction();
        if ($id) {
            $stmt=$pdo->prepare("UPDATE employees SET full_name=?,phone=?,position=?,hire_date=?,commission_percent=? WHERE id=?");
            $stmt->execute([$name,$phone,$position,$_POST['hire_date'] ?: date('Y-m-d'),(float)$_POST['commission_percent'],$id]);
            $pdo->prepare("DELETE FROM employee_services WHERE employee_id=?")->execute([$id]);
        } else {
            $stmt=$pdo->prepare("INSERT INTO employees(full_name,position,phone,hire_date,commission_percent) VALUES(?,?,?,?,?)");
            $stmt->execute([$name,$position,$phone,$_POST['hire_date'] ?: date('Y-m-d'),(float)$_POST['commission_percent']]);
            $id=(int)$pdo->lastInsertId();
        }
        $ins=$pdo->prepare("INSERT INTO employee_services(employee_id,service_id) VALUES(?,?)");
        foreach(array_unique($services) as $sid) $ins->execute([$id,$sid]);
        $pdo->commit(); go('?ok=Мастер сохранён');
    }
    if ($action === 'delete_master') {
        $id=(int)$_POST['id'];
        $count=$pdo->prepare("SELECT COUNT(*) FROM appointments WHERE employee_id=?");
        $count->execute([$id]);
        if ($count->fetchColumn()) throw new RuntimeException('Нельзя удалить мастера: с ним связаны записи или история работ. Можно сохранить его данные в базе.');
        $pdo->prepare("DELETE FROM employee_services WHERE employee_id=?")->execute([$id]);
        $pdo->prepare("DELETE FROM work_schedule WHERE employee_id=?")->execute([$id]);
        $pdo->prepare("DELETE FROM employees WHERE id=?")->execute([$id]);
        go('?ok=Мастер удалён');
    }
    if ($action === 'save_schedule') {
        $id=(int)($_POST['id'] ?? 0); $eid=(int)$_POST['employee_id'];
        $vals=[$eid,(int)$_POST['weekday'],$_POST['start_time'],$_POST['end_time'],$_POST['break_start'] ?: null,$_POST['break_end'] ?: null];
        if ($vals[2] >= $vals[3]) throw new RuntimeException('Время окончания должно быть позже времени начала.');
        if ($id) { $vals[]=$id; $pdo->prepare("UPDATE work_schedule SET employee_id=?,weekday=?,start_time=?,end_time=?,break_start=?,break_end=? WHERE id=?")->execute($vals); }
        else $pdo->prepare("INSERT INTO work_schedule(employee_id,weekday,start_time,end_time,break_start,break_end) VALUES(?,?,?,?,?,?)")->execute($vals);
        go('?page=schedule&employee_id='.$eid.'&ok=График сохранён');
    }
    if ($action === 'delete_schedule') {
        $pdo->prepare("DELETE FROM work_schedule WHERE id=?")->execute([(int)$_POST['id']]);
        go('?page=schedule&employee_id='.(int)$_POST['employee_id'].'&ok=Строка графика удалена');
    }
    if ($action === 'book') {
        $client=(int)$_POST['client_id']; $car=(int)$_POST['car_id']; $service=(int)$_POST['service_id']; $employee=(int)$_POST['employee_id']; $when=$_POST['scheduled_at'];
        $check=$pdo->prepare("SELECT COUNT(*) FROM employee_services WHERE employee_id=? AND service_id=?");
        $check->execute([$employee,$service]);
        if (!$check->fetchColumn()) throw new RuntimeException('Выбранный мастер не оказывает эту услугу.');
        $stmt=$pdo->prepare("INSERT INTO appointments(client_id,car_id,service_id,employee_id,scheduled_at,status) VALUES(?,?,?,?,?,'scheduled')");
        $stmt->execute([$client,$car,$service,$employee,str_replace('T',' ',$when).':00']);
        go('?page=appointment&ok=Предварительная запись создана');
    }
} catch(Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $error=$e->getMessage();
}

$services=$pdo->query("SELECT id,name FROM services ORDER BY name")->fetchAll();
$masters=$pdo->query("SELECT id,full_name FROM employees WHERE position IN ('master','senior_master') AND dismissal_date IS NULL ORDER BY full_name")->fetchAll();

?><!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>СТО — управление</title><link rel="stylesheet" href="style.css"></head><body>
<header><h1>Автосервис — система учёта</h1><nav class="nav"><a href="index.php">Мастера</a><a href="?page=appointment">Предварительная запись</a></nav></header><main>
<?php if($success): ?><div class="notice"><?=h($success)?></div><?php endif; ?>
<?php if($error): ?><div class="error"><?=h($error)?></div><?php endif; ?>

<?php if($page==='masters'): ?>
<section class="panel"><h2>Мастера СТО</h2><p class="muted">Действующие мастера, отсортированные по фамилии.</p>
<table><thead><tr><th>ФИО</th><th>Должность</th><th>Телефон</th><th>Специализация</th><th>Действия</th></tr></thead><tbody>
<?php
$rows=$pdo->query("SELECT e.*, GROUP_CONCAT(s.name, ', ') AS specialties FROM employees e LEFT JOIN employee_services es ON es.employee_id=e.id LEFT JOIN services s ON s.id=es.service_id WHERE e.position IN ('master','senior_master') AND e.dismissal_date IS NULL GROUP BY e.id ORDER BY (CASE WHEN instr(e.full_name,' ')>0 THEN substr(e.full_name,1,instr(e.full_name,' ')-1) ELSE e.full_name END),e.full_name")->fetchAll();
foreach($rows as $r): ?>
<tr><td><?=h($r['full_name'])?></td><td><?= $r['position']==='senior_master'?'Старший мастер':'Мастер' ?></td><td><?=h($r['phone'])?></td><td><?=h($r['specialties'] ?: 'Не указана')?></td><td><div class="actions">
<a class="btn" href="?page=master_form&id=<?=$r['id']?>">Редактировать</a>
<a class="btn secondary" href="?page=schedule&employee_id=<?=$r['id']?>">График</a>
<a class="btn secondary" href="?page=works&employee_id=<?=$r['id']?>">Выполненные работы</a>
<form class="inline" method="post" onsubmit="return confirm('Удалить мастера?')"><input type="hidden" name="action" value="delete_master"><input type="hidden" name="id" value="<?=$r['id']?>"><button class="danger">Удалить</button></form>
</div></td></tr><?php endforeach; ?>
</tbody></table><p><a class="btn" href="?page=master_form">Добавить мастера</a></p></section>

<?php elseif($page==='master_form'):
$id=(int)($_GET['id']??0); $m=['full_name'=>'','phone'=>'','position'=>'master','hire_date'=>date('Y-m-d'),'commission_percent'=>30]; $selected=[];
if($id){$q=$pdo->prepare("SELECT * FROM employees WHERE id=?");$q->execute([$id]);$m=$q->fetch() ?: $m;$q=$pdo->prepare("SELECT service_id FROM employee_services WHERE employee_id=?");$q->execute([$id]);$selected=array_map('intval',array_column($q->fetchAll(),'service_id'));}
?>
<section class="panel"><h2><?=$id?'Редактирование мастера':'Новый мастер'?></h2><form method="post"><input type="hidden" name="action" value="save_master"><input type="hidden" name="id" value="<?=$id?>">
<label>ФИО</label><input name="full_name" required value="<?=h($m['full_name'])?>"><label>Телефон</label><input name="phone" required value="<?=h($m['phone'])?>">
<label>Должность</label><select name="position"><option value="master" <?=$m['position']==='master'?'selected':''?>>Мастер</option><option value="senior_master" <?=$m['position']==='senior_master'?'selected':''?>>Старший мастер</option></select>
<label>Дата приёма</label><input type="date" name="hire_date" value="<?=h($m['hire_date'])?>"><label>Процент комиссии</label><input type="number" min="0" max="100" step=".1" name="commission_percent" value="<?=h($m['commission_percent'])?>">
<label>Услуги (специализация)</label><?php foreach($services as $s): ?><label style="display:block;font-weight:normal"><input style="width:auto" type="checkbox" name="services[]" value="<?=$s['id']?>" <?=in_array((int)$s['id'],$selected,true)?'checked':''?>> <?=h($s['name'])?></label><?php endforeach; ?>
<button>Сохранить</button><a class="btn secondary" href="index.php">Отмена</a></form></section>

<?php elseif($page==='schedule'):
$eid=(int)($_GET['employee_id']??0);$q=$pdo->prepare("SELECT full_name FROM employees WHERE id=?");$q->execute([$eid]);$employee=$q->fetchColumn() ?: 'Мастер';$edit=null;
if(isset($_GET['edit'])){$q=$pdo->prepare("SELECT * FROM work_schedule WHERE id=?");$q->execute([(int)$_GET['edit']]);$edit=$q->fetch();}
$q=$pdo->prepare("SELECT * FROM work_schedule WHERE employee_id=? ORDER BY weekday,start_time");$q->execute([$eid]);$sched=$q->fetchAll();
?>
<section class="panel"><h2>График работы: <?=h($employee)?></h2><table><tr><th>День</th><th>Рабочее время</th><th>Перерыв</th><th>Действия</th></tr><?php foreach($sched as $s): ?><tr><td><?=weekdays()[$s['weekday']]?></td><td><?=h($s['start_time'])?>–<?=h($s['end_time'])?></td><td><?=h($s['break_start'] ?: '—')?><?= $s['break_end']?' – '.h($s['break_end']):'' ?></td><td><a class="btn" href="?page=schedule&employee_id=<?=$eid?>&edit=<?=$s['id']?>">Изменить</a><form class="inline" method="post" onsubmit="return confirm('Удалить запись графика?')"><input type="hidden" name="action" value="delete_schedule"><input type="hidden" name="id" value="<?=$s['id']?>"><input type="hidden" name="employee_id" value="<?=$eid?>"><button class="danger">Удалить</button></form></td></tr><?php endforeach; ?></table></section>
<section class="panel"><h2><?=$edit?'Изменить запись графика':'Добавить рабочий день'?></h2><form method="post"><input type="hidden" name="action" value="save_schedule"><input type="hidden" name="id" value="<?=$edit['id']??0?>"><input type="hidden" name="employee_id" value="<?=$eid?>">
<label>День недели</label><select name="weekday"><?php foreach(weekdays() as $n=>$day): ?><option value="<?=$n?>" <?=($edit['weekday']??1)==$n?'selected':''?>><?=$day?></option><?php endforeach; ?></select>
<div class="grid"><div><label>Начало</label><input type="time" name="start_time" required value="<?=h($edit['start_time']??'09:00')?>"></div><div><label>Окончание</label><input type="time" name="end_time" required value="<?=h($edit['end_time']??'18:00')?>"></div><div><label>Начало перерыва</label><input type="time" name="break_start" value="<?=h($edit['break_start']??'13:00')?>"></div><div><label>Окончание перерыва</label><input type="time" name="break_end" value="<?=h($edit['break_end']??'14:00')?>"></div></div><button>Сохранить</button><a class="btn secondary" href="?page=schedule&employee_id=<?=$eid?>">Очистить форму</a><a class="btn secondary" href="index.php">К мастерам</a></form></section>

<?php elseif($page==='works'):
$eid=(int)($_GET['employee_id']??0);$q=$pdo->prepare("SELECT full_name FROM employees WHERE id=?");$q->execute([$eid]);$employee=$q->fetchColumn()?:'Мастер';
$q=$pdo->prepare("SELECT w.completed_at,w.revenue,s.name AS service,c.brand,c.model,c.license_plate FROM work_orders w JOIN services s ON s.id=w.service_id JOIN cars c ON c.id=w.car_id WHERE w.employee_id=? ORDER BY w.completed_at DESC");$q->execute([$eid]);$works=$q->fetchAll();?>
<section class="panel"><h2>Выполненные работы: <?=h($employee)?></h2><table><tr><th>Дата</th><th>Услуга</th><th>Автомобиль</th><th>Стоимость</th></tr><?php foreach($works as $w): ?><tr><td><?=h($w['completed_at'])?></td><td><?=h($w['service'])?></td><td><?=h($w['brand'].' '.$w['model'].' ('.$w['license_plate'].')')?></td><td><?=number_format((float)$w['revenue'],2,',',' ')?> ₽</td></tr><?php endforeach; ?></table><p><a class="btn secondary" href="index.php">К мастерам</a></p></section>

<?php elseif($page==='appointment'):
$clients=$pdo->query("SELECT id,full_name FROM clients ORDER BY full_name")->fetchAll();
$cars=$pdo->query("SELECT id,client_id,brand,model,license_plate FROM cars ORDER BY brand,model")->fetchAll();
?>
<section class="panel"><h2>Предварительная запись</h2><form method="post"><input type="hidden" name="action" value="book">
<label>Клиент</label><select name="client_id" id="client" required><option value="">Выберите клиента</option><?php foreach($clients as $c): ?><option value="<?=$c['id']?>"><?=h($c['full_name'])?></option><?php endforeach; ?></select>
<label>Автомобиль</label><select name="car_id" id="car" required><option value="">Сначала выберите клиента</option><?php foreach($cars as $c): ?><option data-client="<?=$c['client_id']?>" value="<?=$c['id']?>"><?=h($c['brand'].' '.$c['model'].' '.$c['license_plate'])?></option><?php endforeach; ?></select>
<label>Услуга</label><select name="service_id" id="service" required><option value="">Выберите услугу</option><?php foreach($services as $s): ?><option value="<?=$s['id']?>"><?=h($s['name'])?></option><?php endforeach; ?></select>
<label>Мастер</label><select name="employee_id" id="employee" required><option value="">Сначала выберите услугу</option></select>
<label>Дата и время</label><input type="datetime-local" name="scheduled_at" required min="<?=date('Y-m-d\TH:i')?>">
<button>Записать клиента</button></form><p class="muted">Список мастеров автоматически ограничивается специалистами выбранной услуги. Время дополнительно следует сверять с графиком мастера.</p></section>
<script>
const service=document.getElementById('service'), employee=document.getElementById('employee'), client=document.getElementById('client'), car=document.getElementById('car');
client.addEventListener('change',()=>{[...car.options].forEach(o=>{if(o.value)o.hidden=o.dataset.client!==client.value});car.value='';});
service.addEventListener('change',async()=>{employee.innerHTML='<option value="">Загрузка...</option>';if(!service.value){employee.innerHTML='<option value="">Сначала выберите услугу</option>';return;}const r=await fetch('api.php?service_id='+encodeURIComponent(service.value));const data=await r.json();employee.innerHTML='<option value="">Выберите мастера</option>';data.forEach(m=>{const o=document.createElement('option');o.value=m.id;o.textContent=m.full_name;employee.append(o);});});
</script>
<?php else: ?><section class="panel"><h2>Страница не найдена</h2><a href="index.php">На главную</a></section><?php endif; ?>
<p class="footer">Лабораторная работа 8 · PHP + SQLite</p></main></body></html>
