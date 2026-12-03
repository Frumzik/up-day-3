<?php
date_default_timezone_set("Asia/Yekaterinburg");

// Трейт: "у объекта есть дата создания". Подключаем и к Post, и к Comment.
trait Timestampable {
    public $createdAt;

    public function initTimestamp() {
        $this->createdAt = date("d.m.Y H:i");
    }
}

// Контракт: всё, что выводится на странице, обязано иметь render()
interface Renderable {
    public function render();
}

class User {
    public $name;

    public function __construct($name) {
        $this->name = trim($name) !== "" ? trim($name) : "Гость";
    }

    public function getRole() { return "Автор"; }
    public function canDelete() { return false; }
}

class Admin extends User {
    public function getRole() { return "Администратор"; }
    public function canDelete() { return true; }
}

class Comment implements Renderable {
    use Timestampable;

    public $author;
    public $text;

    public function __construct($author, $text) {
        $this->author = $author;
        $this->text = $text;
        $this->initTimestamp();
    }

    public function render() {
        $a = htmlspecialchars($this->author);
        $t = nl2br(htmlspecialchars($this->text));
        return "<div class='comment'><b>$a</b> "
            . "<small>({$this->createdAt})</small><br>$t</div>";
    }
}

class Post implements Renderable {
    use Timestampable;

    const PREVIEW_LENGTH = 120;

    public $id;
    public $author;
    public $title;
    public $text;
    public $likes = 0;
    private $comments = []; // массив объектов Comment (композиция)

    public function __construct($id, $author, $title, $text) {
        $this->id = $id;
        $this->author = $author;
        $this->title = $title;
        $this->text = $text;
        $this->initTimestamp();
    }

    public function addComment(Comment $c) {
        $this->comments[] = $c;
    }

    public function getComments() {
        return $this->comments;
    }

    public function commentsCount() {
        return count($this->comments);
    }

    public function like() {
        $this->likes++;
    }

    // $full = true — весь текст (страница поста), false — анонс
    // $q — параметры адреса (например, "role=admin&"), чтобы не терять роль
    public function render($full = false, $q = "") {
        $t = htmlspecialchars($this->title);
        $a = htmlspecialchars($this->author);

        $isLong = mb_strlen($this->text) > self::PREVIEW_LENGTH;
        $text = $full || !$isLong
            ? $this->text
            : mb_substr($this->text, 0, self::PREVIEW_LENGTH) . "…";
        $x = nl2br(htmlspecialchars($text));

        $html = "<div class='post'>";
        $html .= $full
            ? "<h2>$t</h2>"
            : "<h2><a href='?{$q}post={$this->id}'>$t</a></h2>";
        $html .= "<small>$a • {$this->createdAt} • "
            . "комментариев: {$this->commentsCount()}</small>";
        $html .= "<p>$x</p>";
        if (!$full && $isLong) {
            $html .= "<p><a href='?{$q}post={$this->id}'>Читать далее →</a></p>";
        }
        $back = $full ? "&post={$this->id}" : "";
        $html .= "<a class='like' href='?{$q}like={$this->id}$back'>❤ {$this->likes}</a>";
        $html .= "</div>";
        return $html;
    }
}

class Blog {
    private $posts = [];
    private $file = "blog.json";

    public function addPost(Post $p) {
        // новые посты — в начало списка
        array_unshift($this->posts, $p);
    }

    public function all() { return $this->posts; }

    public function nextId() {
        $max = 0;
        foreach ($this->posts as $p) {
            if ($p->id > $max) $max = $p->id;
        }
        return $max + 1;
    }

    public function findPost($id) {
        foreach ($this->posts as $p) {
            if ($p->id === $id) return $p;
        }
        return null;
    }

    public function removePost($id) {
        $this->posts = array_values(array_filter(
            $this->posts, fn($p) => $p->id !== $id
        ));
    }

    public function save() {
        $data = [];
        foreach ($this->posts as $p) {
            $comments = [];
            foreach ($p->getComments() as $c) {
                $comments[] = ["author" => $c->author, "text" => $c->text,
                               "createdAt" => $c->createdAt];
            }
            $data[] = ["id" => $p->id, "author" => $p->author,
                       "title" => $p->title, "text" => $p->text,
                       "createdAt" => $p->createdAt, "likes" => $p->likes,
                       "comments" => $comments];
        }
        file_put_contents($this->file,
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    public function load() {
        if (!file_exists($this->file)) return;
        $data = json_decode(file_get_contents($this->file), true);
        foreach ($data ?? [] as $a) {
            $p = new Post($a["id"], $a["author"], $a["title"], $a["text"]);
            $p->createdAt = $a["createdAt"]; // восстанавливаем дату
            $p->likes = $a["likes"] ?? 0;    // восстанавливаем лайки
            foreach ($a["comments"] ?? [] as $ca) {
                $c = new Comment($ca["author"], $ca["text"]);
                $c->createdAt = $ca["createdAt"];
                $p->addComment($c);
            }
            $this->posts[] = $p;
        }
    }
}

$blog = new Blog();
$blog->load();

// "вход": роль выбирается через адресную строку (?role=admin)
$isAdmin = ($_GET["role"] ?? "") === "admin";
$q = $isAdmin ? "role=admin&" : "";          // префикс для ссылок
$home = "index.php" . ($isAdmin ? "?role=admin" : "");
$name = $_POST["name"] ?? "";                 // имя из формы
$user = $isAdmin ? new Admin($name !== "" ? $name : "Админ") : new User($name);

// новый пост
if (isset($_POST["title"], $_POST["text"])) {
    if (trim($_POST["title"]) !== "" && trim($_POST["text"]) !== "") {
        $blog->addPost(new Post($blog->nextId(), $user->name,
            trim($_POST["title"]), trim($_POST["text"])));
        $blog->save();
    }
    header("Location: $home"); exit;
}

// новый комментарий к посту
if (isset($_POST["comment_text"], $_POST["post_id"])) {
    $post = $blog->findPost((int)$_POST["post_id"]);
    if ($post && trim($_POST["comment_text"]) !== "") {
        $post->addComment(new Comment($user->name, trim($_POST["comment_text"])));
        $blog->save();
    }
    $back = isset($_POST["back_to_post"]) ? "index.php?{$q}post=" . (int)$_POST["post_id"] : $home;
    header("Location: $back"); exit;
}

// лайк
if (isset($_GET["like"])) {
    $post = $blog->findPost((int)$_GET["like"]);
    if ($post) {
        $post->like();
        $blog->save();
    }
    $back = isset($_GET["post"]) ? "index.php?{$q}post=" . (int)$_GET["post"] : $home;
    header("Location: $back"); exit;
}

// удаление поста — ТОЛЬКО администратор (проверка на сервере)
if (isset($_GET["delete"]) && $user->canDelete()) {
    $blog->removePost((int)$_GET["delete"]);
    $blog->save();
    header("Location: index.php?role=admin"); exit;
}

// страница одного поста (?post=ID) или общий список
$single = null;
if (isset($_GET["post"])) {
    $single = $blog->findPost((int)$_GET["post"]);
}
$posts = $single ? [$single] : $blog->all();
?>
<!DOCTYPE html>
<html lang="ru"><head>
    <meta charset="UTF-8"><title>Мини-блог</title>
    <style>
        body { font-family: sans-serif; max-width: 700px; margin: 30px auto; }
        .post { border: 1px solid #ddd; border-radius: 10px; padding: 12px 18px; margin-top: 20px; }
        .post h2 a { color: inherit; text-decoration: none; }
        .post h2 a:hover { text-decoration: underline; }
        .like { text-decoration: none; color: #c0392b; }
        .comment { background: #f6f0e7; border-radius: 8px; padding: 8px 12px; margin: 6px 0 6px 20px; }
        form { background: #fbeee0; padding: 12px; border-radius: 8px; margin: 10px 0; }
        textarea, input[type=text] { width: 95%; margin: 4px 0; }
    </style>
</head><body>
    <h1>Мини-блог</h1>
    <p>Вы вошли как: <b><?= $user->getRole() ?></b>
       | <a href="?role=admin">войти как админ</a>
       | <a href="./">войти как автор</a></p>

    <?php if ($single): ?>
        <p><a href="<?= $home ?>">← Все посты</a></p>
    <?php else: ?>
        <form method="post" action="<?= $home ?>">
            <b>Новый пост</b><br>
            <input type="text" name="name" placeholder="Ваше имя"><br>
            <input type="text" name="title" placeholder="Заголовок" required><br>
            <textarea name="text" rows="3" placeholder="Текст поста" required></textarea><br>
            <button>Опубликовать</button>
        </form>
    <?php endif; ?>

    <?php if (count($posts) === 0): ?>
        <p>Постов пока нет.</p>
    <?php endif; ?>

    <?php foreach ($posts as $post): ?>
        <?= $post->render($single !== null, $q) ?>

        <?php foreach ($post->getComments() as $c): ?>
            <?= $c->render() ?>
        <?php endforeach; ?>

        <form method="post" action="<?= $home ?>">
            <input type="hidden" name="post_id" value="<?= $post->id ?>">
            <?php if ($single): ?><input type="hidden" name="back_to_post" value="1"><?php endif; ?>
            <input type="text" name="name" placeholder="Ваше имя">
            <input type="text" name="comment_text" placeholder="Ваш комментарий..." required>
            <button>Отправить</button>
        </form>

        <?php if ($user->canDelete()): ?>
            <a href="?role=admin&delete=<?= $post->id ?>">🗑 Удалить пост</a>
        <?php endif; ?>
    <?php endforeach; ?>
</body></html>
