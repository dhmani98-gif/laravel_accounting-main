<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="SmartBooks accounting for US and European small businesses: invoicing, bookkeeping and tax-ready workflows.">
    <title>SmartBooks | محاسبة جاهزة للنمو في أمريكا وأوروبا</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Tajawal:wght@400;500;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --ink:#122033; --muted:#617083; --navy:#112a46; --blue:#2161ff; --mint:#dff8ee; --line:#e6edf4; }
        * { box-sizing:border-box; }
        body { margin:0; color:var(--ink); background:#f8fbff; font-family:'Inter','Tajawal',sans-serif; }
        .hero { background: radial-gradient(circle at 85% 10%,#dce8ff 0,transparent 32%), linear-gradient(135deg,#f8fbff 0%,#edf5ff 100%); }
        .navbar { padding:1.1rem 0; background:rgba(248,251,255,.88); backdrop-filter:blur(12px); }
        .brand { color:var(--navy); font-weight:800; letter-spacing:-.03em; font-size:1.35rem; }
        .brand-mark { width:34px;height:34px;display:inline-grid;place-items:center;border-radius:10px;background:var(--blue);color:#fff;margin-left:.5rem; }
        .nav-link { color:var(--ink)!important; font-weight:600; }
        .hero-copy { padding:6.5rem 0 5rem; }
        .eyebrow { display:inline-flex; gap:.5rem; align-items:center; color:var(--blue); background:#eaf0ff; border-radius:999px; padding:.45rem .85rem; font-weight:700; font-size:.85rem; }
        h1 { font-size:clamp(2.5rem,5vw,4.7rem); line-height:1.03; letter-spacing:-.06em; font-weight:800; max-width:680px; margin:1.4rem 0; }
        .lead { color:var(--muted); font-size:1.15rem; line-height:1.75; max-width:610px; }
        .btn-primary { background:var(--blue); border-color:var(--blue); padding:.85rem 1.35rem; font-weight:700; }
        .btn-outline-dark { padding:.85rem 1.35rem; font-weight:700; }
        .dashboard-card { border:1px solid var(--line); border-radius:24px; background:#fff; box-shadow:0 24px 70px rgba(25,58,110,.15); padding:1.2rem; transform:rotate(1.5deg); }
        .metric { border:1px solid var(--line); border-radius:15px; padding:1rem; }
        .metric strong { font-size:1.55rem; display:block; }
        .metric small { color:var(--muted); }
        .section { padding:5.5rem 0; }
        .section-title { font-weight:800; letter-spacing:-.04em; font-size:2.4rem; }
        .section-subtitle { color:var(--muted); max-width:650px; }
        .feature { height:100%; background:#fff; border:1px solid var(--line); border-radius:18px; padding:1.6rem; }
        .feature i { color:var(--blue); font-size:1.4rem; background:#edf2ff; border-radius:12px; padding:.8rem; margin-bottom:1rem; }
        .feature h3 { font-size:1.15rem; font-weight:800; }
        .feature p { color:var(--muted); line-height:1.7; margin-bottom:0; }
        .market { background:var(--navy); color:#fff; border-radius:28px; padding:2.5rem; }
        .market p { color:#c6d4e5; }
        .market-chip { display:inline-block; border:1px solid rgba(255,255,255,.2); border-radius:999px; padding:.5rem .8rem; margin:.25rem; color:#e9f0f8; }
        footer { border-top:1px solid var(--line); color:var(--muted); padding:2rem 0; }
        @media(max-width:767px){ .hero-copy{padding:4rem 0 3rem}.dashboard-card{margin-top:2rem;transform:none} h1{font-size:2.8rem}.market{padding:1.5rem} }
    </style>
</head>
<body>
<header class="hero">
    <nav class="navbar navbar-expand-lg">
        <div class="container">
            <a class="navbar-brand brand" href="{{ route('landing') }}"><span class="brand-mark"><i class="fas fa-chart-line"></i></span>SmartBooks</a>
            <div class="d-flex align-items-center gap-2 ms-auto">
                <a class="nav-link d-none d-md-inline" href="#features">المزايا</a>
                <a class="nav-link" href="{{ route('login') }}">تسجيل الدخول</a>
                <a class="btn btn-primary rounded-pill" href="{{ route('register') }}">ابدأ مجانًا</a>
            </div>
        </div>
    </nav>
    <div class="container hero-copy">
        <div class="row align-items-center g-5">
            <div class="col-lg-7">
                <span class="eyebrow"><i class="fas fa-globe"></i> جاهز للشركات في الولايات المتحدة وأوروبا</span>
                <h1>محاسبة واضحة تساعدك على النمو بثقة.</h1>
                <p class="lead">فواتير، مصروفات، تقارير، وربط ضريبي منظم للشركات الصغيرة والفرق المالية. ابدأ بإعداد بلدك وعملتك ولغتك، ثم اعمل من مساحة واحدة.</p>
                <div class="d-flex flex-wrap gap-2 mt-4">
                    <a class="btn btn-primary rounded-pill" href="{{ route('register') }}">أنشئ حسابك خلال دقائق <i class="fas fa-arrow-left me-2"></i></a>
                    <a class="btn btn-outline-dark rounded-pill" href="#features">اكتشف المنصة</a>
                </div>
                <p class="small text-muted mt-3"><i class="fas fa-check-circle text-success"></i> تجربة مجانية لمدة 14 يومًا، بلا بطاقة ائتمانية</p>
            </div>
            <div class="col-lg-5">
                <div class="dashboard-card">
                    <div class="d-flex justify-content-between align-items-center mb-4"><strong>Financial overview</strong><span class="badge text-bg-success">Live</span></div>
                    <div class="row g-2 mb-3"><div class="col-6"><div class="metric"><small>Revenue</small><strong>$48,260</strong><span class="text-success small">+12.8%</span></div></div><div class="col-6"><div class="metric"><small>Receivables</small><strong>$9,840</strong><span class="text-primary small">24 open</span></div></div></div>
                    <div class="p-3 rounded-4" style="background:#f4f8ff"><div class="d-flex justify-content-between small mb-2"><span>Tax-ready records</span><strong>86%</strong></div><div class="progress" style="height:9px"><div class="progress-bar" style="width:86%;background:#2161ff"></div></div></div>
                    <div class="d-flex gap-2 mt-3 small text-muted"><span><i class="fas fa-shield-halved text-primary"></i> Audit trail</span><span><i class="fas fa-file-invoice text-primary"></i> Tax forms</span></div>
                </div>
            </div>
        </div>
    </div>
</header>
<main>
    <section id="features" class="section"><div class="container"><div class="text-center mb-5"><h2 class="section-title">كل ما تحتاجه في سير عمل واحد</h2><p class="section-subtitle mx-auto">صممنا التجربة لتبدأ بسرعة، وتبقى بياناتك مرتبة عندما يحين وقت المراجعة أو الإقرار.</p></div><div class="row g-4"><div class="col-md-4"><div class="feature"><i class="fas fa-file-invoice-dollar"></i><h3>فواتير ومصروفات</h3><p>تابع الدخل والمصروفات والمدفوعات مع عملة شركتك وتقارير قابلة للمراجعة.</p></div></div><div class="col-md-4"><div class="feature"><i class="fas fa-scale-balanced"></i><h3>جاهز للضريبة</h3><p>ابدأ بتعريفات 1040 و1120 وUStVA واربط الحقول بمصادرها المحاسبية.</p></div></div><div class="col-md-4"><div class="feature"><i class="fas fa-users-gear"></i><h3>فريق متعدد اللغات</h3><p>اختر العربية أو الإنجليزية أو الألمانية لكل مستخدم، مع إعداد الدولة والعملة من البداية.</p></div></div></div></div></section>
    <section class="section pt-0"><div class="container"><div class="market"><div class="row align-items-center g-4"><div class="col-lg-7"><h2 class="section-title text-white">ابدأ بالسوق الذي تعمل فيه.</h2><p>للشركة الأمريكية إعدادات بالدولار ونماذج دخل الشركات والأفراد. وللشركة الألمانية إعدادات باليورو وتدفق Umsatzsteuer-Voranmeldung. البنية قابلة للتوسع حسب الولاية والكيان.</p></div><div class="col-lg-5 text-lg-end"><span class="market-chip">United States · USD</span><span class="market-chip">Germany · EUR</span><span class="market-chip">English · Deutsch · العربية</span></div></div></div></div></section>
</main>
<footer><div class="container d-flex flex-wrap justify-content-between gap-2"><span>© {{ date('Y') }} SmartBooks</span><span>محاسبة عملية للشركات التي تريد أن تنمو</span></div></footer>
</body>
</html>
