<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>إنشاء حساب | SmartBooks</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Tajawal:wght@400;500;700;800&display=swap" rel="stylesheet">
    <style>
        :root{--navy:#122a46;--blue:#2161ff;--muted:#64748b;--line:#e3eaf3}*{box-sizing:border-box}body{margin:0;background:#f4f8fd;color:var(--navy);font-family:'Inter','Tajawal',sans-serif}.shell{min-height:100vh}.side{background:linear-gradient(145deg,#122a46,#1c4d7a);color:#fff;padding:4rem 3rem}.side p{color:#c7d8e8;line-height:1.8}.side li{margin-bottom:1rem;color:#e8f1f9}.brand{font-weight:800;font-size:1.35rem}.brand-mark{display:inline-grid;place-items:center;background:#3d77ff;border-radius:10px;width:34px;height:34px;margin-left:.5rem}.form-wrap{padding:2rem 1rem}.card{border:1px solid var(--line);border-radius:22px;box-shadow:0 18px 55px rgba(20,54,100,.08)}.form-control,.form-select{border-color:var(--line);border-radius:10px;padding:.75rem}.form-control:focus,.form-select:focus{border-color:var(--blue);box-shadow:0 0 0 .2rem rgba(33,97,255,.12)}.btn-primary{background:var(--blue);border-color:var(--blue);padding:.8rem;font-weight:700}.setup{background:#f4f7ff;border-radius:14px;padding:1rem}.setup strong{font-size:1.2rem}.muted{color:var(--muted)}@media(min-width:992px){.side{min-height:100vh}.form-wrap{padding:4rem 5vw}}
    </style>
</head>
<body>
<div class="container-fluid"><div class="row shell">
    <aside class="col-lg-5 side d-flex flex-column justify-content-center"><a class="brand text-white text-decoration-none mb-5" href="{{ route('landing') }}"><span class="brand-mark"><i class="fas fa-chart-line"></i></span>SmartBooks</a><h1 class="display-5 fw-bold mb-3">إعداد واضح من أول خطوة.</h1><p class="fs-5">اختر السوق الذي تعمل فيه، وسنجهز لك العملة واللغة وبداية تدفق الضرائب المناسب لشركتك.</p><ul class="list-unstyled mt-4"><li><i class="fas fa-check-circle text-info ms-2"></i> الولايات المتحدة: USD وملفات 1040 و1120</li><li><i class="fas fa-check-circle text-info ms-2"></i> ألمانيا: EUR وUStVA كبداية</li><li><i class="fas fa-check-circle text-info ms-2"></i> تجربة مجانية لمدة 14 يومًا</li></ul></aside>
    <main class="col-lg-7 form-wrap"><div class="mx-auto" style="max-width:700px"><div class="d-flex justify-content-between align-items-center mb-4"><a class="text-decoration-none fw-bold" href="{{ route('landing') }}"><i class="fas fa-arrow-right ms-2"></i>الصفحة الرئيسية</a><span class="muted small">لديك حساب؟ <a href="{{ route('login') }}">تسجيل الدخول</a></span></div><div class="card bg-white p-4 p-md-5"><div class="mb-4"><span class="badge rounded-pill text-bg-primary mb-3">14 يومًا مجانًا</span><h2 class="fw-bold">أنشئ مساحة شركتك</h2><p class="muted mb-0">لا نطلب بطاقة ائتمانية. يمكنك تعديل الإعدادات لاحقًا.</p></div>
        @if ($errors->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="POST" action="{{ route('register.store') }}">@csrf
            <div class="row g-3"><div class="col-md-6"><label for="first_name" class="form-label">الاسم الأول</label><input class="form-control" id="first_name" name="first_name" value="{{ old('first_name') }}" required autocomplete="given-name"></div><div class="col-md-6"><label for="last_name" class="form-label">اسم العائلة</label><input class="form-control" id="last_name" name="last_name" value="{{ old('last_name') }}" required autocomplete="family-name"></div>
            <div class="col-12"><label for="email" class="form-label">البريد المهني</label><input type="email" class="form-control" id="email" name="email" value="{{ old('email') }}" required autocomplete="email"></div>
            <div class="col-md-6"><label for="password" class="form-label">كلمة المرور</label><input type="password" class="form-control" id="password" name="password" required minlength="6" autocomplete="new-password"></div><div class="col-md-6"><label for="password_confirmation" class="form-label">تأكيد كلمة المرور</label><input type="password" class="form-control" id="password_confirmation" name="password_confirmation" required minlength="6" autocomplete="new-password"></div>
            <div class="col-12"><label for="company_name" class="form-label">اسم الشركة</label><input class="form-control" id="company_name" name="company_name" value="{{ old('company_name') }}" required autocomplete="organization"></div>
            <div class="col-md-6"><label for="country_code" class="form-label">السوق والدولة</label><select class="form-select" id="country_code" name="country_code" required>@foreach ($countries as $code=>$config)<option value="{{ $code }}" {{ old('country_code','US')===$code?'selected':'' }}>{{ $config['name_ar'] }} · {{ $config['currency'] }}</option>@endforeach</select></div>
            <div class="col-md-6"><label for="language" class="form-label">لغة الواجهة</label><select class="form-select" id="language" name="language" required>@foreach ($languages as $code=>$label)<option value="{{ $code }}" {{ old('language','en')===$code?'selected':'' }}>{{ $label }}</option>@endforeach</select></div>
            <div class="col-md-7"><label for="city" class="form-label">المدينة</label><select class="form-select" id="city" name="city" required></select></div><div class="col-md-5"><label class="form-label">العملة</label><div class="setup h-100 d-flex align-items-center gap-2"><i class="fas fa-coins text-primary"></i><div><strong id="currencyPreview">USD</strong><div class="muted small">عملة التقارير الافتراضية</div></div></div></div>
            </div>
            <div class="setup mt-4"><div class="d-flex gap-2"><i class="fas fa-file-shield text-primary mt-1"></i><div><strong id="taxPreview">US tax-ready setup</strong><p class="muted small mb-0" id="taxDescription">ابدأ ببيانات منظمة لنماذج الدخل الأساسية.</p></div></div></div>
            <button class="btn btn-primary w-100 mt-4" type="submit">إنشاء الحساب وبدء التجربة <i class="fas fa-arrow-left me-2"></i></button>
        </form>
    </div></div></div></main>
</div></div>
<script>
const configs=@json($countries, JSON_UNESCAPED_UNICODE), country=document.getElementById('country_code'), city=document.getElementById('city'), currency=document.getElementById('currencyPreview'), tax=document.getElementById('taxPreview'), desc=document.getElementById('taxDescription'), oldCity=@json(old('city'));
function sync(){const c=configs[country.value]||{}, cities=Array.isArray(c.cities)?c.cities:[];city.innerHTML='<option value="">اختر المدينة</option>';cities.forEach(x=>{const o=new Option(x,x);if(x===oldCity)o.selected=true;city.add(o)});currency.textContent=c.currency||'USD';tax.textContent=c.tax_label||'Tax-ready setup';desc.textContent=c.tax_description||'إعدادات ضريبية منظمة قابلة للتوسع.';}
country.addEventListener('change',sync);sync();
</script>
</body></html>
