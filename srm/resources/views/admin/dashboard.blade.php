@extends('layouts.app')
@section('title', 'Bosh sahifa — BiligAI')
@section('crumb', 'Bosh sahifa')
@section('content')
<div class="page-head">
    <div>
        <h1>Bosh sahifa</h1>
        <p class="sub">O'quv markazi umumiy ko'rsatkichlari va tezkor boshqaruv</p>
    </div>
    <div class="page-actions">
        <a class="btn ghost" href="/admin/users"><x-icon name="plus" size="16" />Foydalanuvchi</a>
        <a class="btn" href="/teacher"><x-icon name="radio" size="16" />Jonli darslar</a>
    </div>
</div>

<div class="grid g4" style="margin-bottom:20px">
    <a href="/admin/users?role=TEACHER" class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">O'qituvchilar</span>
            <span class="kpi-ico"><x-icon name="graduation-cap" size="19" /></span>
        </div>
        <div class="stat">{{ $counts['TEACHER'] ?? 0 }}</div>
        <div class="kpi-foot">Ro'yxatni ko'rish <x-icon name="arrow-right" size="14" /></div>
    </a>

    <a href="/admin/users?role=STUDENT" class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">O'quvchilar</span>
            <span class="kpi-ico green"><x-icon name="users" size="19" /></span>
        </div>
        <div class="stat">{{ $counts['STUDENT'] ?? 0 }}</div>
        <div class="kpi-foot">Ro'yxatni ko'rish <x-icon name="arrow-right" size="14" /></div>
    </a>

    <a href="/admin/users?role=PARENT" class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Ota-onalar</span>
            <span class="kpi-ico amber"><x-icon name="heart" size="19" /></span>
        </div>
        <div class="stat">{{ $counts['PARENT'] ?? 0 }}</div>
        <div class="kpi-foot">Ro'yxatni ko'rish <x-icon name="arrow-right" size="14" /></div>
    </a>

    <a href="/admin/groups" class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Faol guruhlar</span>
            <span class="kpi-ico blue"><x-icon name="layers" size="19" /></span>
        </div>
        <div class="stat">{{ $groups }}</div>
        <div class="kpi-foot">Guruhlarni boshqarish <x-icon name="arrow-right" size="14" /></div>
    </a>
</div>

<div class="grid g2">
    <div class="card">
        <div class="card-head">
            <h2><x-icon name="sparkles" size="18" /> Boshlash tartibi</h2>
            <span class="badge brand plain">3 qadam</span>
        </div>
        <div class="step-list">
            <div class="step-item">
                <span class="step-num">1</span>
                <div style="flex:1">
                    <div style="font-weight:700;margin-bottom:2px">Fan va xonalarni sozlang</div>
                    <div class="muted">Markazdagi o'quv fanlari va sinfxonalarni kiriting.</div>
                    <div style="margin-top:8px"><a class="btn ghost sm" href="/admin/catalog">Fanlar va xonalar <x-icon name="arrow-right" size="14" /></a></div>
                </div>
            </div>
            <div class="step-item">
                <span class="step-num">2</span>
                <div style="flex:1">
                    <div style="font-weight:700;margin-bottom:2px">Foydalanuvchilarni qo'shing</div>
                    <div class="muted">O'qituvchi, o'quvchi va ota-onalarni ro'yxatdan o'tkazing hamda ota-onani farzandga bog'lang.</div>
                    <div style="margin-top:8px"><a class="btn ghost sm" href="/admin/users">Foydalanuvchilar <x-icon name="arrow-right" size="14" /></a></div>
                </div>
            </div>
            <div class="step-item">
                <span class="step-num">3</span>
                <div style="flex:1">
                    <div style="font-weight:700;margin-bottom:2px">Guruh va dars jadvali</div>
                    <div class="muted">Guruh yarating, o'quvchilarni biriktiring, haftalik slot qo'shib darslarni generatsiya qiling.</div>
                    <div style="margin-top:8px"><a class="btn ghost sm" href="/admin/groups">Guruhlar <x-icon name="arrow-right" size="14" /></a></div>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2><x-icon name="shield" size="18" /> Tezkor bo'limlar</h2>
        </div>
        <div class="item-list">
            <a href="/admin/exams" class="item-row" style="text-decoration:none;color:inherit">
                <div style="display:flex;align-items:center;gap:12px">
                    <span class="kpi-ico amber" style="width:34px;height:34px"><x-icon name="award" size="17" /></span>
                    <div>
                        <div style="font-weight:600">Imtihonlar jadvali</div>
                        <div class="muted">Guruhlar bo'yicha nazorat va imtihonlarni rejalashtirish</div>
                    </div>
                </div>
                <x-icon name="arrow-right" size="16" class="muted" />
            </a>
            <a href="/admin/devices" class="item-row" style="text-decoration:none;color:inherit">
                <div style="display:flex;align-items:center;gap:12px">
                    <span class="kpi-ico blue" style="width:34px;height:34px"><x-icon name="smartphone" size="17" /></span>
                    <div>
                        <div style="font-weight:600">Qurilmalar va bloklash darajasi</div>
                        <div class="muted">O'quvchi telefonlarining enforcement holatini kuzatish</div>
                    </div>
                </div>
                <x-icon name="arrow-right" size="16" class="muted" />
            </a>
            <a href="/teacher" class="item-row" style="text-decoration:none;color:inherit">
                <div style="display:flex;align-items:center;gap:12px">
                    <span class="kpi-ico green" style="width:34px;height:34px"><x-icon name="radio" size="17" /></span>
                    <div>
                        <div style="font-weight:600">Jonli darslar nazorati</div>
                        <div class="muted">Bugungi darslar, QR kod va telefon blokirovka monitori</div>
                    </div>
                </div>
                <x-icon name="arrow-right" size="16" class="muted" />
            </a>
        </div>
    </div>
</div>
@endsection
