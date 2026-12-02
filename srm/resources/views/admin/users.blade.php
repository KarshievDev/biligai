@extends('layouts.app')
@section('title', 'Foydalanuvchilar — BiligAI')
@section('crumb', 'Foydalanuvchilar')
@section('content')
@php
    $roles = ['TEACHER' => "O'qituvchi", 'STUDENT' => "O'quvchi", 'PARENT' => 'Ota-ona', 'ADMIN' => 'Admin'];
    $roleNames = $roles + ['DIRECTOR' => 'Direktor'];
    $roleTone = ['TEACHER' => 'brand', 'STUDENT' => 'green', 'PARENT' => 'amber', 'ADMIN' => 'blue'];
    $avatarTone = ['TEACHER' => '', 'STUDENT' => 'teal', 'PARENT' => 'amber', 'ADMIN' => 'slate'];
@endphp
<div class="page-head">
    <div>
        <h1>Foydalanuvchilar</h1>
        <p class="sub">O'qituvchilar, o'quvchilar, ota-onalar va administratorlarni boshqarish</p>
    </div>
    <span class="badge brand plain">{{ $users->count() }} ta natija</span>
</div>

<div class="card">
    <div class="card-head">
        <h2><x-icon name="plus" size="18" /> Yangi foydalanuvchi qo'shish</h2>
    </div>
    <form method="post" action="/admin/users" class="grid g4" style="align-items:end">
        @csrf
        <label>Rol
            <select name="role" id="newUserRole">
                @foreach ($roles as $k => $v)
                    <option value="{{ $k }}" @selected(old('role', 'STUDENT') === $k)>{{ $v }}</option>
                @endforeach
            </select>
        </label>
        <label>F.I.Sh<input name="full_name" value="{{ old('full_name') }}" placeholder="Aliyev Vali" required></label>
        <label>Telefon<input name="phone" value="{{ old('phone') }}" placeholder="+998 90 123 45 67" inputmode="tel" required></label>
        <label>Parol (kamida 8 belgi)
            <div class="input-wrap has-right">
                <input type="password" name="password" minlength="8" placeholder="••••••••" required>
                <button type="button" class="input-btn-right" data-toggle-pass aria-label="Parolni ko'rsatish">
                    <span data-eye><x-icon name="eye" size="16" /></span>
                    <span data-eye-off style="display:none"><x-icon name="eye-off" size="16" /></span>
                </button>
            </div>
        </label>
        <label id="studentCodeWrap">O'quvchi kodi (ixtiyoriy)<input name="student_code" value="{{ old('student_code') }}" placeholder="Masalan: ST-104"></label>
        <div>
            <button class="btn" type="submit"><x-icon name="plus" size="16" />Qo'shish</button>
        </div>
    </form>
</div>

<div class="card flush">
    <div style="padding:16px 20px;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
        <div class="filter-pills">
            <a class="filter-pill {{ $role === '' ? 'on' : '' }}" href="/admin/users{{ $search ? '?q='.urlencode($search) : '' }}">Hammasi</a>
            @foreach ($roles as $k => $v)
                <a class="filter-pill {{ $role === $k ? 'on' : '' }}" href="/admin/users?role={{ $k }}{{ $search ? '&q='.urlencode($search) : '' }}">{{ $v }}</a>
            @endforeach
        </div>
        <form method="get" class="row" style="align-items:center" data-no-lock>
            @if ($role)<input type="hidden" name="role" value="{{ $role }}">@endif
            <div class="input-wrap has-left" style="margin-top:0;width:240px">
                <span class="input-ico-left"><x-icon name="search" size="15" /></span>
                <input name="q" value="{{ $search }}" placeholder="Ism yoki telefon…">
            </div>
            <button class="btn ghost" type="submit">Qidirish</button>
            @if ($search || $role)
                <a class="btn ghost" href="/admin/users">Tozalash</a>
            @endif
        </form>
    </div>

    @if ($users->isEmpty())
        <div class="empty">
            <div class="empty-ico"><x-icon name="users" size="22" /></div>
            <div><b>Hech narsa topilmadi</b></div>
            <div class="muted">Qidiruv so'zini o'zgartiring yoki yangi foydalanuvchi qo'shing.</div>
        </div>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Foydalanuvchi</th>
                        <th>Rol</th>
                        <th>Telefon</th>
                        <th>Parol</th>
                        <th>Holat</th>
                        <th>Ota-ona bog'lanishi</th>
                        <th style="text-align:right">Amal</th>
                    </tr>
                </thead>
                <tbody>
                @foreach ($users as $u)
                    @php
                        $parts = preg_split('/\s+/u', trim((string) $u->full_name)) ?: ['U'];
                        $ini = mb_strtoupper(mb_substr($parts[0], 0, 1) . (isset($parts[1]) ? mb_substr($parts[1], 0, 1) : ''));
                        $linkedParents = $links[$u->id] ?? collect();
                        $pw = $passwords[$u->id] ?? null;
                    @endphp
                    <tr>
                        <td>
                            <div style="display:flex;align-items:center;gap:10px">
                                <div class="avatar sm {{ $avatarTone[$u->role] ?? '' }}">{{ $ini }}</div>
                                <div>
                                    <div style="font-weight:600">{{ $u->full_name }}</div>
                                    @if ($u->student_code)
                                        <span class="muted" style="font-size:12px">#{{ $u->student_code }}</span>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td><span class="badge {{ $roleTone[$u->role] ?? '' }} plain">{{ $roleNames[$u->role] ?? $u->role }}</span></td>
                        <td class="num" style="white-space:nowrap">{{ $u->phone }}</td>
                        <td style="white-space:nowrap">
                            @if (in_array($u->role, ['ADMIN', 'DIRECTOR'], true))
                                <span class="badge plain"><x-icon name="shield" size="12" /> Himoyalangan</span>
                            @else
                                @if ($pw !== null)
                                    <div style="display:inline-flex;align-items:center;gap:4px">
                                        <code data-pw-val style="padding:3px 7px;border-radius:6px;background:var(--bg);border:1px solid var(--line);font-size:12.5px;letter-spacing:.03em">••••••••</code>
                                        <button type="button" class="icon-btn" style="width:28px;height:28px;border-radius:7px" data-pw-toggle="{{ $pw }}" title="Ko'rish / Yashirish" aria-label="Parolni ko'rish">
                                            <x-icon name="eye" size="14" />
                                        </button>
                                        <button type="button" class="icon-btn" style="width:28px;height:28px;border-radius:7px" data-pw-copy="{{ $pw }}" title="Nusxa olish" aria-label="Parolni nusxa olish">
                                            <x-icon name="copy" size="14" />
                                        </button>
                                    </div>
                                @else
                                    <span class="muted" style="font-size:12.5px">Saqlanmagan</span>
                                @endif
                                <details style="margin-top:4px">
                                    <summary style="cursor:pointer;font-size:12px;font-weight:600;color:var(--brand);list-style:none">Parolni yangilash</summary>
                                    <form method="post" action="/admin/users/{{ $u->id }}/password" class="row" style="margin-top:6px">
                                        @csrf
                                        <input type="text" name="password" minlength="8" placeholder="Yangi parol (min 8)" style="width:150px;margin-top:0;padding:5px 8px;font-size:12.5px" required>
                                        <button class="btn soft sm" type="submit">Saqlash</button>
                                    </form>
                                </details>
                            @endif
                        </td>
                        <td>
                            <span class="badge {{ $u->status === 'ACTIVE' ? 'green' : 'red' }}">
                                {{ $u->status === 'ACTIVE' ? 'Faol' : 'Bloklangan' }}
                            </span>
                        </td>
                        <td>
                            @if ($u->role === 'STUDENT')
                                @if ($linkedParents->isNotEmpty())
                                    <div style="display:flex;gap:4px;flex-wrap:wrap;margin-bottom:6px">
                                        @foreach ($linkedParents as $lp)
                                            <span class="badge plain">{{ $lp->full_name }}</span>
                                        @endforeach
                                    </div>
                                @else
                                    <span class="muted" style="font-size:12.5px">Bog'lanmagan</span>
                                @endif
                                <details style="margin-top:4px">
                                    <summary style="cursor:pointer;font-size:12.5px;font-weight:600;color:var(--brand);list-style:none">+ Ota-ona bog'lash</summary>
                                    <form method="post" action="/admin/students/{{ $u->id }}/parent" class="row" style="margin-top:8px">
                                        @csrf
                                        <select name="parent_id" style="width:165px;margin-top:0" required>
                                            <option value="">Ota-ona…</option>
                                            @foreach ($parents as $p)<option value="{{ $p->id }}">{{ $p->full_name }}</option>@endforeach
                                        </select>
                                        <select name="relation" style="width:105px;margin-top:0">
                                            <option value="FATHER">Ota</option>
                                            <option value="MOTHER">Ona</option>
                                            <option value="GUARDIAN">Vasiy</option>
                                            <option value="OTHER">Boshqa</option>
                                        </select>
                                        <button class="btn soft sm" type="submit">Bog'lash</button>
                                    </form>
                                </details>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                        <td style="text-align:right;white-space:nowrap">
                            @if ($u->role === 'STUDENT')
                                <a class="btn ghost sm" href="/admin/students/{{ $u->id }}">Profil</a>
                            @endif
                            @if ($u->id !== auth()->id())
                                <form method="post" action="/admin/users/{{ $u->id }}/toggle" style="display:inline">
                                    @csrf
                                    <button class="btn {{ $u->status === 'ACTIVE' ? 'danger-soft' : 'soft' }} sm" type="submit">
                                        {{ $u->status === 'ACTIVE' ? 'Bloklash' : 'Faollashtirish' }}
                                    </button>
                                </form>
                            @else
                                <span class="badge plain">Siz</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
@push('scripts')
<script>
(function(){
  const sel = document.getElementById('newUserRole');
  const wrap = document.getElementById('studentCodeWrap');
  const sync = () => { if (wrap && sel) wrap.style.display = sel.value === 'STUDENT' ? '' : 'none'; };
  sel?.addEventListener('change', sync);
  sync();

  document.addEventListener('click', async (e) => {
    const tog = e.target.closest('[data-pw-toggle]');
    if (tog) {
      const codeEl = tog.parentElement?.querySelector('[data-pw-val]');
      if (!codeEl) return;
      const shown = tog.dataset.shown === '1';
      codeEl.textContent = shown ? '••••••••' : tog.dataset.pwToggle;
      tog.dataset.shown = shown ? '0' : '1';
      return;
    }
    const cpy = e.target.closest('[data-pw-copy]');
    if (cpy) {
      try {
        await navigator.clipboard.writeText(cpy.dataset.pwCopy);
        App.toast('Parol nusxalandi');
      } catch (_) {
        App.toast('Parol: ' + cpy.dataset.pwCopy);
      }
    }
  });
})();
</script>
@endpush
