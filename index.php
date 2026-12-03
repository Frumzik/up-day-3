<?php
date_default_timezone_set("Asia/Yekaterinburg"); // время Челябинска

class Task {
    public $id;
    public $title;
    public $done = false;          // по умолчанию задача не выполнена
    public $priority = "normal";   // normal | important
    public $created;               // дата создания

    public function __construct($id, $title, $priority = "normal") {
        $this->id = $id;
        $this->title = $title;
        $this->priority = $priority === "important" ? "important" : "normal";
        $this->created = date("d.m.Y H:i");
    }

    // переключить статус "выполнено / не выполнено"
    public function toggle() {
        $this->done = !$this->done;
    }

    public function isImportant() {
        return $this->priority === "important";
    }

    // превратить объект в массив (для сохранения в файл)
    public function toArray() {
        return [
            "id"       => $this->id,
            "title"    => $this->title,
            "done"     => $this->done,
            "priority" => $this->priority,
            "created"  => $this->created,
        ];
    }

    // восстановить объект из массива (статический метод-фабрика)
    public static function fromArray($a) {
        $task = new Task($a["id"], $a["title"], $a["priority"] ?? "normal");
        $task->done = $a["done"];
        $task->created = $a["created"] ?? "";
        return $task;
    }
}

class TaskList {
    private $tasks = [];            // массив объектов Task
    private $file = "tasks.json";   // файл-хранилище

    public function add(Task $t) {
        $this->tasks[] = $t;
    }

    public function all() {
        return $this->tasks;
    }

    // id для новой задачи: максимальный существующий + 1
    public function nextId() {
        $max = 0;
        foreach ($this->tasks as $t) {
            if ($t->id > $max) $max = $t->id;
        }
        return $max + 1;
    }

    public function find($id) {
        foreach ($this->tasks as $t) {
            if ($t->id === $id) return $t;
        }
        return null;
    }

    public function remove($id) {
        $this->tasks = array_values(array_filter(
            $this->tasks,
            fn($t) => $t->id !== $id
        ));
    }

    // сколько задач выполнено
    public function countDone() {
        $n = 0;
        foreach ($this->tasks as $t) {
            if ($t->done) $n++;
        }
        return $n;
    }

    // фильтр: all | active | done, результат отсортирован
    public function filter($mode) {
        $result = array_filter($this->tasks, function ($t) use ($mode) {
            if ($mode === "active") return !$t->done;
            if ($mode === "done")   return $t->done;
            return true;
        });
        return $this->sort(array_values($result));
    }

    // сортировка: важные невыполненные → обычные невыполненные → выполненные
    private function sort($tasks) {
        usort($tasks, function ($a, $b) {
            return $this->rank($a) <=> $this->rank($b) ?: $a->id <=> $b->id;
        });
        return $tasks;
    }

    private function rank(Task $t) {
        if ($t->done) return 2;
        return $t->isImportant() ? 0 : 1;
    }

    public function save() {
        $data = [];
        foreach ($this->tasks as $t) {
            $data[] = $t->toArray();
        }
        file_put_contents(
            $this->file,
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );
    }

    public function load() {
        if (!file_exists($this->file)) return;
        $data = json_decode(file_get_contents($this->file), true);
        foreach ($data ?? [] as $a) {
            $this->tasks[] = Task::fromArray($a);
        }
    }
}

$list = new TaskList();
$list->load();

// текущий фильтр (сохраняем его при переходах)
$filter = $_GET["filter"] ?? "all";
if (!in_array($filter, ["all", "active", "done"])) $filter = "all";
$back = "index.php?filter=" . $filter;

// 1. Добавление задачи
if (isset($_POST["title"]) && trim($_POST["title"]) !== "") {
    $list->add(new Task($list->nextId(), trim($_POST["title"]), $_POST["priority"] ?? "normal"));
    $list->save();
    header("Location: $back");
    exit;
}

// 2. Переключение статуса
if (isset($_GET["toggle"])) {
    $task = $list->find((int)$_GET["toggle"]);
    if ($task) {
        $task->toggle();
        $list->save();
    }
    header("Location: $back");
    exit;
}

// 3. Удаление
if (isset($_GET["delete"])) {
    $list->remove((int)$_GET["delete"]);
    $list->save();
    header("Location: $back");
    exit;
}

$total = count($list->all());
$done  = $list->countDone();
$left  = $total - $done;
$shown = $list->filter($filter);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Мой список задач</title>
    <style>
        body { font-family: sans-serif; max-width: 600px; margin: 30px auto; }
        .done { text-decoration: line-through; color: gray; }
        li { margin: 6px 0; }
        a { color: #047857; text-decoration: none; margin-left: 8px; }
        .stats { color: #555; }
        .filters a { margin: 0 8px 0 0; }
        .filters a.active { font-weight: bold; text-decoration: underline; }
        .date { display: block; font-size: 12px; color: gray; text-decoration: none; }
    </style>
</head>
<body>
    <h1>Мой список задач</h1>

    <p class="stats">Всего задач: <?= $total ?>, выполнено: <?= $done ?>, осталось: <?= $left ?></p>

    <form method="post" action="<?= $back ?>">
        <input type="text" name="title" placeholder="Новая задача..." required>
        <select name="priority">
            <option value="normal">Обычный</option>
            <option value="important">Важный</option>
        </select>
        <button type="submit">Добавить</button>
    </form>

    <p class="filters">
        <a href="?filter=all" class="<?= $filter === "all" ? "active" : "" ?>">Все</a>
        <a href="?filter=active" class="<?= $filter === "active" ? "active" : "" ?>">Активные</a>
        <a href="?filter=done" class="<?= $filter === "done" ? "active" : "" ?>">Выполненные</a>
    </p>

    <ul>
        <?php foreach ($shown as $t): ?>
            <li class="<?= $t->done ? "done" : "" ?>">
                <?= $t->isImportant() ? "❗" : "" ?>
                <?= htmlspecialchars($t->title) ?>
                <a href="?filter=<?= $filter ?>&toggle=<?= $t->id ?>">✓</a>
                <a href="?filter=<?= $filter ?>&delete=<?= $t->id ?>">✖</a>
                <span class="date"><?= htmlspecialchars($t->created) ?></span>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if (count($shown) === 0): ?>
        <p>Пока задач нет. Добавьте первую!</p>
    <?php endif; ?>
</body>
</html>
