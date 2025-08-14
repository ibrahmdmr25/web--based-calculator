<?php
// --- Basit ve güvenli ifade değerlendirici (Shunting-Yard + RPN) ---
// İzinli karakterler: 0-9 . + - * / ( ) ve boşluk
function evaluate_expression($expr) {
    // Trim & basit doğrulama
    $expr = trim($expr);
    if ($expr === '') return '';
    if (!preg_match('/^[0-9\.\+\-\*\/\(\)\s]+$/', $expr)) {
        throw new Exception('Geçersiz karakter!');
    }

    // Tokenize
    $pattern = '/(\d+\.\d+|\d+|[\+\-\*\/\(\)])/';
    if (!preg_match_all($pattern, $expr, $matches)) {
        throw new Exception('İfade çözümlenemedi.');
    }
    $tokens = $matches[0];

    // Shunting-Yard: infix -> RPN
    $out = [];
    $stack = [];
    $prec = ['+' => 1, '-' => 1, '*' => 2, '/' => 2];
    $leftAssoc = ['+' => true, '-' => true, '*' => true, '/' => true];

    $prevToken = null;
    foreach ($tokens as $t) {
        if (is_numeric($t)) {
            $out[] = $t;
        } elseif (isset($prec[$t])) {
            // Ünary eksi/arti desteği: sayıdan, )'dan veya sayı başlangıcından bağımsızsa 0 ekle
            if (($prevToken === null || ($prevToken !== null && ($prevToken === '(' || isset($prec[$prevToken])))) && ($t === '+' || $t === '-')) {
                // örn: (-3) ya da -3+2 => 0 3 -
                $out[] = '0';
            }
            while (!empty($stack)) {
                $top = end($stack);
                if (isset($prec[$top]) && (
                        ($leftAssoc[$t] && $prec[$t] <= $prec[$top]) ||
                        (!$leftAssoc[$t] && $prec[$t] < $prec[$top])
                    )) {
                    $out[] = array_pop($stack);
                } else break;
            }
            $stack[] = $t;
        } elseif ($t === '(') {
            $stack[] = $t;
        } elseif ($t === ')') {
            while (!empty($stack) && end($stack) !== '(') {
                $out[] = array_pop($stack);
            }
            if (empty($stack)) throw new Exception('Eşleşmeyen parantez!');
            array_pop($stack); // '('
        } else {
            throw new Exception('Bilinmeyen token.');
        }
        $prevToken = $t;
    }
    while (!empty($stack)) {
        $op = array_pop($stack);
        if ($op === '(' || $op === ')') throw new Exception('Eşleşmeyen parantez!');
        $out[] = $op;
    }

    // RPN değerlendir
    $st = [];
    foreach ($out as $tk) {
        if (is_numeric($tk)) {
            $st[] = (float)$tk;
        } else {
            if (count($st) < 2) throw new Exception('İşleç/sayı uyumsuzluğu!');
            $b = array_pop($st);
            $a = array_pop($st);
            switch ($tk) {
                case '+': $st[] = $a + $b; break;
                case '-': $st[] = $a - $b; break;
                case '*': $st[] = $a * $b; break;
                case '/':
                    if (abs($b) < 1e-15) throw new Exception('Sıfıra bölme hatası!');
                    $st[] = $a / $b; break;
                default: throw new Exception('Bilinmeyen işleç!');
            }
        }
    }
    if (count($st) !== 1) throw new Exception('İfade hatası!');
    // Gereksiz .0 gösterimini kaldır
    $res = $st[0];
    if (floor($res) == $res) return (string)intval($res);
    return rtrim(rtrim(sprintf('%.12f', $res), '0'), '.');
}

// --- Uygulama durumu (geçmiş) ---
session_start();
if (!isset($_SESSION['history'])) $_SESSION['history'] = [];

// İşlemler
$result = '';
$error  = '';
$expr   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['clear'])) {
        $_SESSION['history'] = [];
    } elseif (isset($_POST['backspace'])) {
        $expr = $_POST['expression'] ?? '';
        $expr = mb_substr($expr, 0, max(0, mb_strlen($expr)-1));
    } elseif (isset($_POST['append'])) {
        $expr = ($_POST['expression'] ?? '') . ($_POST['append'] ?? '');
    } elseif (isset($_POST['equals'])) {
        $expr = $_POST['expression'] ?? '';
        try {
            $result = evaluate_expression($expr);
            $_SESSION['history'][] = $expr . ' = ' . $result;
            $expr = $result; // sonucu ekrana yaz
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    } else {
        // Doğrudan inputtan gönderildiyse
        $expr = $_POST['expression'] ?? '';
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>PHP Hesap Makinesi</title>
<style>
    :root{
        --bg1:#9B30FF; --bg2:#fcb69f;
        --card:#ffffff; --text:#333;
        --accent:#2ecc71; --accent2:#e74c3c; --muted:#666;
        --shadow:0 8px 20px rgba(0,0,0,.12);
        --radius:14px;
    }
    *{box-sizing:border-box}
    body{
        font-family:'Segoe UI', system-ui, -apple-system, Arial, sans-serif;
        background: linear-gradient(135deg,var(--bg1),var(--bg2));
        min-height:100vh; margin:0; padding:24px; color:var(--text);
        display:flex; align-items:center; justify-content:center;
    }
    .wrap{
        width: min(680px, 95vw);
        display:grid; grid-template-columns: 1fr;
        gap:18px;
    }
    .card{
        background:var(--card); border-radius:var(--radius);
        box-shadow:var(--shadow); padding:18px;
    }
    h1{ margin:0 0 8px; text-align:center; font-weight:700; }
    .display{
        display:flex; flex-direction:column; gap:10px;
    }
    .input{
        width:100%; border:1px solid #ddd; border-radius:12px;
        padding:14px 16px; font-size:20px; outline:none;
        box-shadow: inset 0 1px 2px rgba(0,0,0,.05);
    }
    .error{
        color:var(--accent2); font-size:14px; text-align:center;
    }
    .grid{
        display:grid; grid-template-columns: repeat(4, 1fr);
        gap:10px; margin-top:8px;
    }
    .btn{
        border:none; border-radius:12px; padding:14px 0; font-size:16px;
        cursor:pointer; transition:transform .05s ease, box-shadow .2s ease;
        box-shadow: 0 2px 6px rgba(0,0,0,.1); background:#f7f7f7;
    }
    .btn:hover{ transform: translateY(-1px);}
    .op{ background:#eef3ff;}
    .eq{ background:linear-gradient(45deg, #28a745, #45d06f); color:#fff; }
    .clear{ background:linear-gradient(45deg,#ff6b6b,#ff8e72); color:#fff;}
    .back{ background:#ffeaa7; }
    .history{
        max-height:220px; overflow:auto; padding:8px 12px; border-radius:10px;
        background:#fafafa; border:1px solid #eee; font-family:ui-monospace,Consolas,monospace;
    }
    .muted{ color:var(--muted); font-size:13px; text-align:center; }
</style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <h1>🧮 PHP Hesap Makinesi</h1>
        <form method="post" class="display">
            <input class="input" type="text" name="expression" placeholder="Örn: (12.5+3)*2/5"
                   value="<?php echo htmlspecialchars($expr ?? '', ENT_QUOTES, 'UTF-8'); ?>" />
            <?php if ($error): ?>
                <div class="error">Hata: <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>

            <!-- Tuş Takımı -->
            <div class="grid">
                <?php
                // Satır satır tuşlar
                $rows = [
                    ['7','8','9','/'],
                    ['4','5','6','*'],
                    ['1','2','3','-'],
                    ['0','.','(',')'],
                ];
                foreach ($rows as $row) {
                    foreach ($row as $k) {
                        $cls = in_array($k, ['+','-','*','/','(',')']) ? 'btn op' : 'btn';
                        echo '<button class="'.$cls.'" name="append" value="'.htmlspecialchars($k,ENT_QUOTES).'" type="submit">'.$k.'</button>';
                    }
                }
                ?>
                <button class="btn op" name="append" value="+" type="submit">+</button>
                <button class="btn back" name="backspace" value="1" type="submit">⌫</button>
                <button class="btn clear" name="clear" value="1" type="submit" onclick="return confirm('Geçmiş temizlensin mi?')">C</button>
                <button class="btn eq" name="equals" value="1" type="submit">=</button>
            </div>
        </form>
        <p class="muted">İpucu: Parantez kullanabilir, ondalık için nokta yazabilirsin (örn: 3.14).</p>
    </div>

    <div class="card">
        <h2 style="margin:0 0 8px;">📜 Geçmiş</h2>
        <?php if (empty($_SESSION['history'])): ?>
            <div class="history">Henüz işlem yok.</div>
        <?php else: ?>
            <div class="history">
                <?php foreach (array_reverse($_SESSION['history']) as $line): ?>
                    <div><?php echo htmlspecialchars($line, ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
