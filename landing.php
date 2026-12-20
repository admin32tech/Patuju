<?php
session_start();
header('Content-Type: text/html; charset=UTF-8');

// Mapa oficial de imágenes realistas por ID del catálogo base
$imagenesPorId = [
    1  => 'saltena_grande.png',
    2  => 'saltena_grande_especial.png',
    3  => 'saltena_pequena.png',
    4  => 'saltena_pequena_especial.png',
    5  => 'saltena_reventadita.png',
    6  => 'soda_pequena.png',
    7  => 'soda_cola_personal.png',
    8  => 'soda_cola_1l.png',
    9  => 'soda_cola_2l.png',
    10 => 'soda_cola_3l.png',
    11 => 'jugo_del_valle_2l.png',
    12 => 'jugo_del_valle_3l.png',
    13 => 'soda_la_cabana_2l.png',
    14 => 'agua_mineral.png',
    15 => 'jugo_guineo.png',
    16 => 'refresco_papaya.png',
];

$sucursales = [];
$productos = [];
$db_connected = false;

if (file_exists(__DIR__ . '/config/database.php')) {
    try {
        // Evitar que getDB() corte la ejecución con JSON si MySQL está apagado
        $envFile = getenv('PATUJU_ENV_FILE') ?: __DIR__ . '/.env';
        $env = file_exists($envFile) ? (parse_ini_file($envFile) ?: []) : [];
        $dbHost = getenv('PATUJU_DB_HOST') ?: ($env['DB_HOST'] ?? 'localhost');
        $dbName = getenv('PATUJU_DB_NAME') ?: ($env['DB_NAME'] ?? 'patuju_pos');
        $dbUser = getenv('PATUJU_DB_USER') ?: ($env['DB_USER'] ?? 'root');
        $dbPass = getenv('PATUJU_DB_PASS') ?: ($env['DB_PASS'] ?? '');
        $dbCharset = getenv('PATUJU_DB_CHARSET') ?: ($env['DB_CHARSET'] ?? 'utf8mb4');

        $dsn = "mysql:host={$dbHost};dbname={$dbName};charset={$dbCharset}";
        $db = new PDO($dsn, $dbUser, $dbPass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 2,
        ]);

        $stmt = $db->query("SELECT * FROM sucursales WHERE activo = 1 AND es_interna = 0 ORDER BY id");
        $sucursales = $stmt->fetchAll();

        $stmtProd = $db->query("
            SELECT p.id, p.nombre, p.precio, p.categoria_id, p.imagen, p.descripcion,
                   c.nombre AS categoria_nombre
            FROM productos p
            JOIN categorias c ON c.id = p.categoria_id
            WHERE p.activo = 1 AND c.activo = 1
            ORDER BY FIELD(p.categoria_id, 1, 3, 2, 4), p.id ASC
        ");
        $productos = $stmtProd->fetchAll();
        $db_connected = true;
    } catch (Throwable $e) {
        $db_connected = false;
    }
}

if (!$db_connected || empty($sucursales)) {
    $sucursales = [
        ['nombre' => 'Patuju Central',           'direccion' => 'Barrio Melchor Pinto #1234',    'telefono' => '+591 2 2441234', 'horario' => '07:00 - 14:00'],
        ['nombre' => 'Patuju Lujan',             'direccion' => 'Av. Lujan-Av. Los Chacos #456', 'telefono' => '+591 2 2425678', 'horario' => '07:00 - 14:00'],
        ['nombre' => 'Patuju Lujan2',            'direccion' => 'Av. Lujan #789',                'telefono' => '+591 2 2223456', 'horario' => '07:00 - 14:00'],
        ['nombre' => 'Patuju 2 de Agosto',       'direccion' => 'Av. 2 de agosto #321',          'telefono' => '+591 2 2771234', 'horario' => '07:30 - 14:30'],
        ['nombre' => 'Patuju Plan3000',          'direccion' => 'Zona Plan 3000 #1500',          'telefono' => '+591 2 2791111', 'horario' => '07:00 - 13:00'],
        ['nombre' => 'Patuju 1Plan3000',         'direccion' => 'Zona Plan 3000 #234',           'telefono' => '+591 4 4251234', 'horario' => '07:00 - 14:00'],
        ['nombre' => 'Patuju 2Plan3000',         'direccion' => 'Zona Plan 3000 #890',           'telefono' => '+591 4 4405678', 'horario' => '07:00 - 14:00'],
        ['nombre' => 'Patuju Santa Cruz Centro', 'direccion' => 'AV. Cañoto #100',               'telefono' => '+591 3 3361234', 'horario' => '07:00 - 14:00'],
        ['nombre' => 'Patuju Equipetrol',        'direccion' => 'Av. San Martín #2500',          'telefono' => '+591 3 3425678', 'horario' => '07:30 - 14:30'],
        ['nombre' => 'Patuju 1',                 'direccion' => 'C. España #45',                 'telefono' => '+591 4 6451234', 'horario' => '07:00 - 13:00'],
        ['nombre' => 'Patuju 2',                 'direccion' => 'Av. 6 de Octubre #678',         'telefono' => '+591 2 5251234', 'horario' => '07:00 - 13:00'],
        ['nombre' => 'Patuju 3',                 'direccion' => 'C. Bolívar #200',               'telefono' => '+591 2 6221234', 'horario' => '07:00 - 13:00'],
        ['nombre' => 'Patuju 4',                 'direccion' => 'Av. Víctor Paz #345',           'telefono' => '+591 4 6641234', 'horario' => '07:00 - 14:00'],
        ['nombre' => 'Patuju 5',                 'direccion' => 'Av. 6 de Agosto #90',           'telefono' => '+591 3 4621234', 'horario' => '07:00 - 13:00'],
        ['nombre' => 'Patuju 6',                 'direccion' => 'Av. 6 de Marzo #4500',          'telefono' => '+591 2 2841234', 'horario' => '06:30 - 13:00'],
    ];
}

if (!$db_connected || empty($productos)) {
    $productos = [
        // Salteñas
        ['id' => 1,  'nombre' => 'Salteña Grande',           'precio' => 7.00,  'categoria_id' => 1, 'categoria_nombre' => 'Salteñas', 'imagen' => 'saltena_grande.png',           'descripcion' => 'Salteña de carne con huevo de codorniz'],
        ['id' => 2,  'nombre' => 'Salteña Grande especial',  'precio' => 8.00,  'categoria_id' => 1, 'categoria_nombre' => 'Salteñas', 'imagen' => 'saltena_grande_especial.png',  'descripcion' => 'Salteña especial de pollo jugosa'],
        ['id' => 3,  'nombre' => 'Salteña Pequeña',          'precio' => 5.00,  'categoria_id' => 1, 'categoria_nombre' => 'Salteñas', 'imagen' => 'saltena_pequena.png',          'descripcion' => 'Salteña pequeña ideal para niños'],
        ['id' => 4,  'nombre' => 'Salteña Pequeña especial', 'precio' => 6.00,  'categoria_id' => 1, 'categoria_nombre' => 'Salteñas', 'imagen' => 'saltena_pequena_especial.png', 'descripcion' => 'Salteña pequeña con huevo de codorniz'],
        ['id' => 5,  'nombre' => 'Salteña Reventadita',      'precio' => 3.50,  'categoria_id' => 1, 'categoria_nombre' => 'Salteñas', 'imagen' => 'saltena_reventadita.png',      'descripcion' => 'Salteña pequeña reventadita y bien dorada'],
        // Jugos del día
        ['id' => 15, 'nombre' => 'Jugo de guineo',           'precio' => 7.00,  'categoria_id' => 3, 'categoria_nombre' => 'Jugos',    'imagen' => 'jugo_guineo.png',              'descripcion' => 'Jugo natural recién licuado'],
        ['id' => 16, 'nombre' => 'Refresco de papaya',       'precio' => 5.00,  'categoria_id' => 3, 'categoria_nombre' => 'Jugos',    'imagen' => 'refresco_papaya.png',          'descripcion' => 'Jugo natural preparado en el día'],
        // Bebidas
        ['id' => 6,  'nombre' => 'Soda pequeña',             'precio' => 5.00,  'categoria_id' => 2, 'categoria_nombre' => 'Bebidas',  'imagen' => 'soda_pequena.png',             'descripcion' => 'Soda clásica refrescante personal'],
        ['id' => 7,  'nombre' => 'Soda Cola Personal',       'precio' => 8.00,  'categoria_id' => 2, 'categoria_nombre' => 'Bebidas',  'imagen' => 'soda_cola_personal.png',       'descripcion' => 'Soda de cola clásica personal'],
        ['id' => 8,  'nombre' => 'Soda Cola 1 Litro',        'precio' => 12.00, 'categoria_id' => 2, 'categoria_nombre' => 'Bebidas',  'imagen' => 'soda_cola_1l.png',             'descripcion' => 'Soda de cola clásica 1L para compartir'],
        ['id' => 9,  'nombre' => 'Soda Cola 2 Litro',        'precio' => 16.00, 'categoria_id' => 2, 'categoria_nombre' => 'Bebidas',  'imagen' => 'soda_cola_2l.png',             'descripcion' => 'Soda de cola clásica familiar 2L'],
        ['id' => 10, 'nombre' => 'Soda Cola 3 Litro',        'precio' => 22.00, 'categoria_id' => 2, 'categoria_nombre' => 'Bebidas',  'imagen' => 'soda_cola_3l.png',             'descripcion' => 'Soda de cola clásica familiar 3L'],
        ['id' => 11, 'nombre' => 'Jugo del Valle 2 L',       'precio' => 17.00, 'categoria_id' => 2, 'categoria_nombre' => 'Bebidas',  'imagen' => 'jugo_del_valle_2l.png',        'descripcion' => 'Jugo del Valle familiar 2L'],
        ['id' => 12, 'nombre' => 'Jugo del Valle 3 L',       'precio' => 21.00, 'categoria_id' => 2, 'categoria_nombre' => 'Bebidas',  'imagen' => 'jugo_del_valle_3l.png',        'descripcion' => 'Jugo del Valle familiar 3L'],
        ['id' => 13, 'nombre' => 'Soda La Cabana 2 L',       'precio' => 6.00,  'categoria_id' => 2, 'categoria_nombre' => 'Bebidas',  'imagen' => 'soda_la_cabana_2l.png',        'descripcion' => 'Soda La Cabana familiar 2L'],
        ['id' => 14, 'nombre' => 'Agua Mineral',             'precio' => 5.00,  'categoria_id' => 2, 'categoria_nombre' => 'Bebidas',  'imagen' => 'agua_mineral.png',             'descripcion' => 'Agua mineral natural sin gas'],
    ];
}

// Resolver imagen realista aunque la BD aún tenga 'default.png' antes de correr actualizar_bd.php
$conteoCategorias = [];
foreach ($productos as &$prod) {
    $pid = (int) ($prod['id'] ?? 0);
    $imgActual = trim((string) ($prod['imagen'] ?? ''));
    if ($imgActual === '' || $imgActual === 'default.png' || !file_exists(__DIR__ . '/assets/img/' . $imgActual)) {
        $prod['imagen'] = $imagenesPorId[$pid] ?? 'default.png';
    }
    $catNombre = (string) ($prod['categoria_nombre'] ?? 'Productos');
    $conteoCategorias[$catNombre] = ($conteoCategorias[$catNombre] ?? 0) + 1;
}
unset($prod);

$cssLanding = 'assets/css/landing.css?v=' . (filemtime(__DIR__ . '/assets/css/landing.css') ?: 1);
$cssZoom    = 'assets/css/zoom.css?v=' . (filemtime(__DIR__ . '/assets/css/zoom.css') ?: 1);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script>
        document.documentElement.classList.add('js');
        window.addEventListener('load', function () {
            setTimeout(function () {
                if (!window.__revealReady) {
                    document.querySelectorAll('.fade-in').forEach(function (el) {
                        el.classList.add('appear');
                    });
                }
            }, 1000);
        });
    </script>
    <title>PATUJU | Salteñería y Tradición Boliviana</title>
    <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="<?= htmlspecialchars($cssLanding) ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($cssZoom) ?>">
</head>
<body>

    <!-- Navbar -->
    <nav class="navbar">
        <div class="container">
            <a href="#inicio" class="logo" aria-label="PATUJU, ir al inicio">PATUJU</a>

            <div class="nav-links" id="navLinks">
                <a href="#inicio">Inicio</a>
                <a href="#nosotros">Nosotros</a>
                <a href="#productos">Productos</a>
                <a href="#sucursales">Sucursales</a>
                <?php if (isset($_SESSION['usuario_id'])): ?>
                    <?php if ($_SESSION['usuario_rol'] === 'admin'): ?>
                        <a href="admin.php" class="btn btn-primary" style="margin-left: 1rem;">Admin</a>
                    <?php else: ?>
                        <a href="index.php" class="btn btn-primary" style="margin-left: 1rem;"><svg class="icon" aria-hidden="true" focusable="false"><use href="assets/img/icons.svg#cart"></use></svg> Ir a Caja</a>
                    <?php endif; ?>
                    <a href="logout.php" class="btn btn-outline" style="margin-left: 0.5rem; border-color: var(--color-danger); color: var(--color-danger);">Salir</a>
                <?php else: ?>
                    <a href="login.php" class="btn btn-primary" style="margin-left: 1rem;">Ingresar</a>
                <?php endif; ?>
            </div>

            <button class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Abrir menú" aria-controls="navLinks" aria-expanded="false">
                <svg class="icon" aria-hidden="true" focusable="false"><use href="assets/img/icons.svg#menu"></use></svg>
            </button>
        </div>
    </nav>

    <!-- Hero Section -->
    <section class="hero" id="inicio">
        <div class="container hero-layout">
            <div class="hero-content fade-in">
                <h1>Salteñas recién horneadas en cada tanda</h1>
                <p>Masa dorada, jigote jugoso con huevo de codorniz y jugos naturales preparados en el día desde 1995.</p>
                <div style="display:flex;flex-wrap:wrap;gap:0.85rem;">
                    <a href="#productos" class="btn btn-primary">Ver catálogo completo</a>
                    <?php if (isset($_SESSION['usuario_id'])): ?>
                        <a href="<?= $_SESSION['usuario_rol'] === 'admin' ? 'admin.php' : 'index.php' ?>" class="btn btn-outline">
                            Ir al Sistema (<?= htmlspecialchars($_SESSION['usuario_nombre']) ?>)
                        </a>
                    <?php else: ?>
                        <a href="login.php" class="btn btn-outline">Portal de personal</a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="hero-img fade-in">
                <img src="assets/img/hero_saltenas.png"
                     alt="Salteña Patuju recién horneada servida en plato"
                     width="800"
                     height="600"
                     style="width:100%;border-radius:14px;border:1px solid var(--color-border);">
            </div>
        </div>
    </section>

    <!-- Nosotros Section -->
    <section id="nosotros">
        <div class="container">
            <div class="nosotros-grid">
                <div class="nosotros-text fade-in">
                    <h2>Nuestra Historia</h2>
                    <p>Más de 25 años llevando el sabor de la salteña boliviana a cada rincón del país. Nuestro compromiso es mantener la receta artesanal horneada por tandas durante toda la mañana.</p>
                    <p>Seleccionamos cuidadosamente cada ingrediente para garantizar el caldo en su punto exacto, nuestro tradicional huevo de codorniz entero en las salteñas especiales y grandes, y una masa dorada firme que nunca se desarma.</p>

                    <div class="stats">
                        <div class="stat-item">
                            <h4><?= count($sucursales) ?></h4>
                            <p>Sucursales activas</p>
                        </div>
                        <div class="stat-item">
                            <h4><?= count($productos) ?></h4>
                            <p>Productos del menú</p>
                        </div>
                    </div>
                </div>
                <div class="nosotros-img fade-in">
                    <img src="assets/img/saltena_grande.png"
                         alt="Salteña Grande Patuju abierta mostrando su jigote de carne y huevo de codorniz"
                         width="560"
                         height="420"
                         loading="lazy">
                </div>
            </div>
        </div>
    </section>

    <!-- Productos Section -->
    <section id="productos" style="background-color: var(--color-surface-2);">
        <div class="container">
            <div class="productos-header fade-in">
                <h2>Nuestro Menú Oficial</h2>
                <p class="productos-lead">Cada producto preparado o refrigerado para acompañar la mañana boliviana.</p>

                <div class="productos-filters" role="group" aria-label="Filtrar productos por categoría">
                    <button type="button" class="cat-pill" data-filter="todos" aria-pressed="true">
                        Todos <span class="cat-pill__count">(<?= count($productos) ?>)</span>
                    </button>
                    <?php foreach ($conteoCategorias as $catNom => $cantidad): ?>
                        <button type="button" class="cat-pill" data-filter="<?= htmlspecialchars($catNom) ?>" aria-pressed="false">
                            <?= htmlspecialchars($catNom) ?> <span class="cat-pill__count">(<?= (int) $cantidad ?>)</span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="productos-grid" id="productosGrid">
                <?php foreach ($productos as $prod): ?>
                    <article class="producto-card fade-in" data-categoria="<?= htmlspecialchars($prod['categoria_nombre']) ?>">
                        <div class="producto-media">
                            <img src="assets/img/<?= htmlspecialchars($prod['imagen']) ?>"
                                 alt="<?= htmlspecialchars($prod['nombre'] . ' — ' . ($prod['descripcion'] ?? '')) ?>"
                                 width="560"
                                 height="420"
                                 loading="lazy"
                                 onerror="this.onerror=null;this.src='assets/img/default.png';"
                                 class="producto-img">
                        </div>
                        <div class="producto-info">
                            <div class="producto-meta">
                                <span class="producto-cat-badge"><?= htmlspecialchars($prod['categoria_nombre']) ?></span>
                                <span class="producto-precio">Bs. <?= number_format((float) $prod['precio'], 2, '.', '') ?></span>
                            </div>
                            <h3><?= htmlspecialchars($prod['nombre']) ?></h3>
                            <p><?= htmlspecialchars($prod['descripcion'] ?? '') ?></p>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Sucursales Section -->
    <section id="sucursales">
        <div class="container">
            <h2 class="fade-in">Nuestras <?= count($sucursales) ?> Sucursales</h2>

            <div class="sucursales-grid">
                <?php foreach ($sucursales as $sucursal): ?>
                <div class="sucursal-card fade-in">
                    <div class="sucursal-header">
                        <div class="sucursal-icon"><svg class="icon" aria-hidden="true" focusable="false"><use href="assets/img/icons.svg#pin"></use></svg></div>
                        <div>
                            <h3 style="font-size: 1.1rem; margin-bottom: 0.2rem;"><?= htmlspecialchars($sucursal['nombre']) ?></h3>
                        </div>
                    </div>
                    <div class="sucursal-info">
                        <p><strong>Dirección:</strong> <?= htmlspecialchars($sucursal['direccion']) ?></p>
                        <p><strong>Teléfono:</strong> <?= htmlspecialchars($sucursal['telefono'] ?? 'No disponible') ?></p>
                        <p><strong>Horario:</strong> <?= htmlspecialchars($sucursal['horario'] ?? '07:00 - 14:00') ?></p>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer>
        <div class="container">
            <div class="footer-grid">
                <div class="footer-col">
                    <a href="#inicio" class="logo" style="margin-bottom: 1rem;" aria-label="PATUJU, ir al inicio">PATUJU</a>
                    <p>Tradición, sabor y calidad desde 1995. Salteñas horneadas por tandas diariamente para ti.</p>
                </div>

                <div class="footer-col">
                    <h4>Enlaces Rápidos</h4>
                    <ul class="footer-links">
                        <li><a href="#inicio">Inicio</a></li>
                        <li><a href="#nosotros">Nosotros</a></li>
                        <li><a href="#productos">Productos</a></li>
                        <li><a href="#sucursales">Sucursales</a></li>
                    </ul>
                </div>

                <div class="footer-col">
                    <h4>Contacto Central</h4>
                    <p>Barrio Melchor Pinto #1234<br>Santa Cruz — Bolivia</p>
                    <p>Tel: +591 2 2441234</p>
                    <p>Email: info@patuju.com.bo</p>
                </div>
            </div>

            <div class="footer-bottom">
                &copy; <?= date('Y') ?> Patuju — Todos los derechos reservados.
            </div>
        </div>
    </footer>

    <!-- Scripts -->
    <script>
        const mobileBtn = document.getElementById('mobileMenuBtn');
        const navLinks = document.getElementById('navLinks');

        mobileBtn.addEventListener('click', () => {
            const abierto = navLinks.classList.toggle('active');
            mobileBtn.setAttribute('aria-expanded', abierto ? 'true' : 'false');
            mobileBtn.setAttribute('aria-label', abierto ? 'Cerrar menú' : 'Abrir menú');
        });

        navLinks.querySelectorAll('a').forEach(link => {
            link.addEventListener('click', () => {
                if (window.innerWidth <= 768) {
                    navLinks.classList.remove('active');
                    mobileBtn.setAttribute('aria-expanded', 'false');
                    mobileBtn.setAttribute('aria-label', 'Abrir menú');
                }
            });
        });

        // Filtro interactivo de categorías de productos
        const filterBtns = document.querySelectorAll('.cat-pill[data-filter]');
        const productCards = document.querySelectorAll('#productosGrid .producto-card');

        filterBtns.forEach(btn => {
            btn.addEventListener('click', () => {
                const filtro = btn.getAttribute('data-filter');
                filterBtns.forEach(b => b.setAttribute('aria-pressed', b === btn ? 'true' : 'false'));
                productCards.forEach(card => {
                    const mostrar = filtro === 'todos' || card.getAttribute('data-categoria') === filtro;
                    card.hidden = !mostrar;
                    if (mostrar) card.classList.add('appear');
                });
            });
        });

        const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const fadeEls = document.querySelectorAll('.fade-in');

        if (!('IntersectionObserver' in window) || reduceMotion) {
            fadeEls.forEach(element => element.classList.add('appear'));
        } else {
            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('appear');
                        observer.unobserve(entry.target);
                    }
                });
            }, { threshold: 0.08, rootMargin: "0px 0px -40px 0px" });

            fadeEls.forEach(element => observer.observe(element));
        }

        window.__revealReady = true;
    </script>
</body>
</html>
