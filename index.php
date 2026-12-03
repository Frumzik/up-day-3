<?php
date_default_timezone_set("Asia/Yekaterinburg");

// контракт: любой элемент каталога умеет рисовать свою карточку
interface Renderable {
    public function render(); // вернуть HTML-код карточки
}

abstract class MediaItem {
    public $title;
    public $year;
    public $isBorrowed = false; // выдано ли издание

    public function __construct($title, $year) {
        $this->title = $title;
        $this->year = (int)$year;
    }

    // каждый потомок обязан назвать свой тип
    abstract public function getType();

    // поиск по названию (без учёта регистра)
    public function matches($query) {
        return $query === ""
            || mb_stripos($this->title, $query) !== false;
    }

    // возраст издания
    public function getAge() {
        return (int)date("Y") - $this->year;
    }

    // выдать / вернуть
    public function toggleBorrow() {
        $this->isBorrowed = !$this->isBorrowed;
    }

    // общая обёртка карточки: серый фон и пометка «на руках» для выданных,
    // ссылка «Выдать»/«Вернуть»
    protected function card($icon, $body, $link) {
        $t = htmlspecialchars($this->title);
        $class = $this->isBorrowed ? "card-item borrowed" : "card-item";
        $mark = $this->isBorrowed ? " <span class='mark'>на руках</span>" : "";
        $action = "";
        if ($link !== "") {
            $text = $this->isBorrowed ? "Вернуть" : "Выдать";
            $action = "<br><a href='$link'>$text</a>";
        }
        return "<div class='$class'>$icon <b>$t</b>$mark<br>"
            . "$body<br>"
            . "<small>Возраст издания: {$this->getAge()} лет</small>"
            . "$action</div>";
    }
}

class Book extends MediaItem implements Renderable {
    public $author;

    public function __construct($title, $year, $author) {
        parent::__construct($title, $year);
        $this->author = $author;
    }

    public function getType() { return "Книга"; }

    public function matches($query) {
        // книга ищется ещё и по автору
        return parent::matches($query)
            || mb_stripos($this->author, $query) !== false;
    }

    public function render($link = "") {
        $a = htmlspecialchars($this->author);
        return $this->card("📖", "{$this->getType()} • $a • {$this->year} г.", $link);
    }
}

class Magazine extends MediaItem implements Renderable {
    public $number;

    public function __construct($title, $year, $number) {
        parent::__construct($title, $year);
        $this->number = (int)$number;
    }

    public function getType() { return "Журнал"; }

    public function render($link = "") {
        return $this->card("📰", "{$this->getType()} • №{$this->number} • {$this->year} г.", $link);
    }
}

class Dvd extends MediaItem implements Renderable {
    public $duration; // продолжительность в минутах

    public function __construct($title, $year, $duration) {
        parent::__construct($title, $year);
        $this->duration = (int)$duration;
    }

    public function getType() { return "DVD"; }

    public function render($link = "") {
        return $this->card("💿", "{$this->getType()} • {$this->duration} мин • {$this->year} г.", $link);
    }
}

class Library {
    private $items = [];
    private $file = "library.json";

    public function add(MediaItem $item) {
        $this->items[] = $item;
    }

    // поиск: возвращает подходящие издания, ключи = номера в массиве
    public function search($query, $sort = "") {
        $result = [];
        foreach ($this->items as $i => $item) {
            if ($item->matches(trim($query))) $result[$i] = $item;
        }
        if ($sort === "year") {
            $result = $this->sortByYear($result);
        }
        return $result;
    }

    // сортировка по году (ключи сохраняются, чтобы ссылки ?borrow=N не сбились)
    private function sortByYear($items) {
        uasort($items, fn($a, $b) => $a->year <=> $b->year);
        return $items;
    }

    public function count() {
        return count($this->items);
    }

    // выдать / вернуть издание по номеру
    public function toggleBorrow($n) {
        if (isset($this->items[$n])) {
            $this->items[$n]->toggleBorrow();
        }
    }

    // статистика по типам
    public function stats() {
        $s = ["books" => 0, "magazines" => 0, "dvds" => 0];
        foreach ($this->items as $item) {
            if ($item instanceof Book)     $s["books"]++;
            if ($item instanceof Magazine) $s["magazines"]++;
            if ($item instanceof Dvd)      $s["dvds"]++;
        }
        return $s;
    }

    public function save() {
        $data = [];
        foreach ($this->items as $item) {
            $data[] = $this->itemToArray($item);
        }
        file_put_contents($this->file,
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    public function load() {
        if (!file_exists($this->file)) return;
        $data = json_decode(file_get_contents($this->file), true);
        foreach ($data ?? [] as $a) {
            // по полю "type" понимаем, объект какого класса создать
            if ($a["type"] === "book") {
                $item = new Book($a["title"], $a["year"], $a["author"]);
            } elseif ($a["type"] === "magazine") {
                $item = new Magazine($a["title"], $a["year"], $a["number"]);
            } elseif ($a["type"] === "dvd") {
                $item = new Dvd($a["title"], $a["year"], $a["duration"]);
            } else {
                continue;
            }
            $item->isBorrowed = $a["borrowed"] ?? false;
            $this->items[] = $item;
        }
    }

    private function itemToArray(MediaItem $item) {
        $data = ["title" => $item->title, "year" => $item->year,
                 "borrowed" => $item->isBorrowed];
        if ($item instanceof Book) {
            $data = ["type" => "book"] + $data + ["author" => $item->author];
        } elseif ($item instanceof Magazine) {
            $data = ["type" => "magazine"] + $data + ["number" => $item->number];
        } elseif ($item instanceof Dvd) {
            $data = ["type" => "dvd"] + $data + ["duration" => $item->duration];
        }
        return $data;
    }
}

$lib = new Library();
$lib->load();

// параметры, которые сохраняем при переходах
$query = $_GET["q"] ?? "";
$sort  = ($_GET["sort"] ?? "") === "year" ? "year" : "";
$params = http_build_query(array_filter(["q" => $query, "sort" => $sort]));
$back = "index.php" . ($params ? "?$params" : "");

// добавление издания
if (isset($_POST["title"], $_POST["year"], $_POST["kind"])) {
    $title = trim($_POST["title"]);
    $year = (int)$_POST["year"];
    if ($title !== "" && $year > 1400 && $year <= (int)date("Y")) {
        if ($_POST["kind"] === "book") {
            $lib->add(new Book($title, $year, trim($_POST["author"] ?? "")));
        } elseif ($_POST["kind"] === "dvd") {
            $lib->add(new Dvd($title, $year, (int)($_POST["duration"] ?? 0)));
        } else {
            $lib->add(new Magazine($title, $year, (int)($_POST["number"] ?? 0)));
        }
        $lib->save();
        header("Location: index.php");
        exit;
    }
}

// выдача / возврат
if (isset($_GET["borrow"])) {
    $lib->toggleBorrow((int)$_GET["borrow"]);
    $lib->save();
    header("Location: $back");
    exit;
}

$found = $lib->search($query, $sort);
$stats = $lib->stats();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8"><title>Библиотека</title>
    <style>
        body { font-family: sans-serif; max-width: 700px; margin: 30px auto; }
        .card-item { border: 1px solid #ccc; border-radius: 8px;
                     padding: 10px 14px; margin: 8px 0; }
        .card-item.borrowed { background: #e5e5e5; color: #666; }
        .mark { font-size: 12px; background: #999; color: #fff;
                border-radius: 4px; padding: 1px 6px; }
        form { margin: 14px 0; padding: 12px; background: #eef2fb; border-radius: 8px; }
        a { color: #1d4ed8; }
    </style>
</head>
<body>
    <h1>Электронная библиотека</h1>

    <p>Книг: <b><?= $stats["books"] ?></b>,
       журналов: <b><?= $stats["magazines"] ?></b>,
       DVD: <b><?= $stats["dvds"] ?></b></p>

    <form method="get">
        <input type="text" name="q" placeholder="Поиск по названию или автору..."
               value="<?= htmlspecialchars($query) ?>">
        <?php if ($sort): ?><input type="hidden" name="sort" value="year"><?php endif; ?>
        <button>Найти</button>
    </form>

    <form method="post">
        <b>Добавить издание:</b><br>
        <select name="kind">
            <option value="book">Книга</option>
            <option value="magazine">Журнал</option>
            <option value="dvd">DVD</option>
        </select>
        <input type="text" name="title" placeholder="Название" required>
        <input type="number" name="year" placeholder="Год" required>
        <input type="text" name="author" placeholder="Автор (для книги)">
        <input type="number" name="number" placeholder="Номер (для журнала)">
        <input type="number" name="duration" placeholder="Минут (для DVD)">
        <button>Добавить</button>
    </form>

    <p>Найдено изданий: <b><?= count($found) ?></b>
       (всего в библиотеке: <?= $lib->count() ?>)
       •
       <?php if ($sort): ?>
           <a href="?<?= http_build_query(array_filter(["q" => $query])) ?>">Без сортировки</a>
       <?php else: ?>
           <a href="?<?= http_build_query(array_filter(["q" => $query, "sort" => "year"])) ?>">Сортировать по году</a>
       <?php endif; ?>
    </p>

    <?php foreach ($found as $i => $item): ?>
        <?= $item->render("?" . http_build_query(array_filter(["q" => $query, "sort" => $sort, "borrow" => (string)$i], fn($v) => $v !== ""))) ?>
    <?php endforeach; ?>
</body>
</html>
