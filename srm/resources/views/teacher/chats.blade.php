@extends('layouts.app')
@php
    $chatPrefix = $chatPrefix ?? '/teacher';
    $activeGroup = $group ?? null;
    $activeId = $activeGroup ? (int) $activeGroup->id : 0;
    $activeSummary = $activeId ? $groups->firstWhere('id', $activeId) : null;
    $emptySub = $emptySub ?? (auth()->user()->role === 'STUDENT' ? "Guruhga qo'shilganingizda chat shu yerda paydo bo'ladi." : "Sizga guruh biriktirilganda chat shu yerda paydo bo'ladi.");
    $ava = [['#FF885E', '#FF516A'], ['#FFCD6A', '#FFA85C'], ['#82B1FF', '#665FFF'], ['#A0DE7E', '#54CB68'], ['#53EDD6', '#28C9B7'], ['#6CCDFA', '#2A9EF1'], ['#E57AD0', '#D669ED']];
    $totalUnread = $groups->sum('unread');
@endphp
@section('title', ($activeGroup ? $activeGroup->name . ' — ' : '') . 'Guruh chatlari — BiligAI')
@section('crumb', 'Guruh chatlari')
@if ($groups->isNotEmpty())
@section('main_class', 'main-chat')
@endif
@section('content')
@if ($groups->isEmpty())
    <div class="page-head">
        <div>
            <h1>Guruh chatlari</h1>
            <p class="sub">Har bir guruh uchun alohida chat — faqat shu guruh o'qituvchisi va o'quvchilari</p>
        </div>
    </div>
    <div class="card empty">
        <div class="empty-ico"><x-icon name="message-circle" size="22" /></div>
        <div><b>Hali chatlar yo'q</b></div>
        <div class="muted">{{ $emptySub }}</div>
    </div>
@else
    @php
        $activeColor = $activeGroup ? $ava[abs($activeId) % count($ava)] : ['#6CCDFA', '#2A9EF1'];
        $activeSubj = $activeSummary['subject'] ?? '';
        $activeMembersCount = isset($members) ? count($members) : ($activeSummary['members'] ?? 0);
    @endphp
    <div class="tg-app {{ $activeGroup ? 'in-chat' : '' }}" id="tgApp"
         data-prefix="{{ $chatPrefix }}"
         data-me="{{ auth()->id() }}"
         data-can-moderate="{{ auth()->user()->role === 'TEACHER' ? '1' : '0' }}"
         data-active="{{ $activeId }}"
         data-initial-members="{{ json_encode($members ?? [], JSON_UNESCAPED_UNICODE) }}">

        <aside class="tg-side" aria-label="Guruh chatlari ro'yxati">
            <div class="tg-side-head">
                <div class="tg-search">
                    <x-icon name="search" size="16" class="tg-search-ico" />
                    <input type="search" id="tgSearch" placeholder="Qidiruv" autocomplete="off" aria-label="Chatlarni qidirish">
                    <button type="button" class="tg-search-x" id="tgSearchClear" aria-label="Qidiruvni tozalash" hidden>
                        <x-icon name="x" size="14" />
                    </button>
                </div>
                <div class="tg-tabs" role="tablist">
                    <button type="button" class="tg-tab active" data-filter="all" role="tab" aria-selected="true">
                        Barchasi <span class="tg-tab-cnt">{{ $groups->count() }}</span>
                    </button>
                    <button type="button" class="tg-tab" data-filter="unread" role="tab" aria-selected="false">
                        O'qilmagan <span class="tg-tab-cnt accent" id="tgUnreadTotal" @if ($totalUnread === 0) hidden @endif>{{ $totalUnread }}</span>
                    </button>
                </div>
            </div>

            <div class="tg-list" id="tgList">
                @foreach ($groups as $g)
                    @php
                        $c = $ava[abs((int) $g['id']) % count($ava)];
                        $isActive = $activeId === (int) $g['id'];
                    @endphp
                    <a href="{{ $chatPrefix }}/groups/{{ $g['id'] }}/chat"
                       class="tg-item {{ $isActive ? 'active' : '' }}"
                       data-gid="{{ $g['id'] }}"
                       data-name="{{ $g['name'] }}"
                       data-subj="{{ $g['subject'] }}"
                       data-members="{{ $g['members'] }}"
                       data-unread="{{ $g['unread'] }}">
                        <div class="tg-ava lg" style="--ava1:{{ $c[0] }};--ava2:{{ $c[1] }}">{{ mb_substr($g['name'], 0, 1) }}</div>
                        <div class="tg-item-body">
                            <div class="tg-item-top">
                                <span class="tg-item-name">{{ $g['name'] }}</span>
                                <span class="tg-item-time" data-iso="{{ $g['lastAt'] ?? '' }}"></span>
                            </div>
                            <div class="tg-item-bottom">
                                <span class="tg-item-last">
                                    @if ($g['last'])
                                        @if (!empty($g['lastSender']))
                                            <span class="tg-sender">{{ $g['lastSender'] }}:</span>
                                        @endif
                                        {{ $g['last'] }}
                                    @else
                                        <span class="tg-muted-sub">{{ $g['subject'] }} · {{ $g['members'] }} a'zo</span>
                                    @endif
                                </span>
                                @if ($g['unread'] > 0)
                                    <span class="tg-unread">{{ $g['unread'] }}</span>
                                @endif
                            </div>
                        </div>
                    </a>
                @endforeach
                <div class="tg-list-empty" id="tgListEmpty" hidden>Mos chat topilmadi</div>
            </div>
        </aside>

        <section class="tg-main" aria-label="Suhbat oynasi">
            <div class="tg-placeholder" id="tgPlaceholder" @if ($activeGroup) hidden @endif>
                <div class="tg-placeholder-pill">Suhbatni boshlash uchun chatni tanlang</div>
            </div>

            <div class="chat" id="chat" @if (!$activeGroup) hidden @endif data-group="{{ $activeId }}" data-me="{{ auth()->id() }}">
                <div class="chat-head">
                    <button type="button" class="tg-back-btn" id="tgBackBtn" title="Orqaga" aria-label="Chatlar ro'yxatiga qaytish">
                        <x-icon name="arrow-left" size="20" />
                    </button>
                    <div class="tg-ava" id="chatAva" style="--ava1:{{ $activeColor[0] }};--ava2:{{ $activeColor[1] }}">{{ $activeGroup ? mb_substr($activeGroup->name, 0, 1) : '' }}</div>
                    <div class="tg-info" id="chatInfoTrigger" role="button" tabindex="0" title="Guruh ma'lumoti">
                        <div class="chat-title" id="chatTitle">{{ $activeGroup?->name ?? '' }}</div>
                        <div class="muted" id="chatMembers">{{ $activeMembersCount }} a'zo{{ $activeSubj ? ' · ' . $activeSubj : '' }}</div>
                    </div>
                    <div class="chat-head-actions">
                        <button type="button" class="tg-head-btn" id="btnMembers" title="Guruh a'zolari" aria-label="Guruh a'zolari">
                            <x-icon name="users" size="19" />
                        </button>
                        @if ($chatPrefix === '/teacher')
                            <a class="tg-head-btn" id="btnGroupLink" href="/teacher/groups/{{ $activeId }}" title="Guruh sahifasi" aria-label="Guruh sahifasi">
                                <x-icon name="layers" size="18" />
                            </a>
                        @endif
                    </div>
                </div>

                <div class="chat-body" id="chatBody">
                    <div class="chat-inner">
                        <div class="chat-more" id="chatMore" style="display:none"><button type="button" class="btn ghost sm" id="chatMoreBtn">Oldingi xabarlar</button></div>
                        <div id="chatList"></div>
                        <div class="chat-empty" id="chatEmpty" style="display:none"><span>Hali xabarlar yo'q. Birinchi bo'lib yozing!</span></div>
                    </div>
                </div>

                <button type="button" class="chat-scrolldown" id="chatScrollDown" title="Pastga tushish" aria-label="Pastga tushish">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                </button>

                <div class="chat-rec" id="chatRec" style="display:none">
                    <video id="recPreview" muted playsinline style="display:none"></video>
                    <span class="rec-dot"></span><b id="recTime">0:00</b>
                    <span class="muted" id="recLabel">Yozilmoqda…</span>
                    <button type="button" class="btn ghost sm" id="recCancel"><x-icon name="x" size="14" /> Bekor</button>
                    <button type="button" class="btn sm" id="recStop"><x-icon name="send" size="14" /> Yuborish</button>
                </div>

                <div class="chat-pending" id="chatPending" style="display:none"></div>

                <form class="chat-compose" id="chatForm" autocomplete="off">
                    <input type="file" id="chatFile" hidden multiple accept="image/*,video/*,audio/*,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.zip,.rar">
                    <div class="tg-field">
                        <textarea id="chatText" rows="1" maxlength="4000" placeholder="Xabar"></textarea>
                        <button type="button" class="icon-btn" id="btnVideo" title="Video xabar yozish" aria-label="Video xabar"><x-icon name="video" size="20" /></button>
                        <button type="button" class="icon-btn" id="btnAttach" title="Fayl / rasm / video biriktirish" aria-label="Fayl biriktirish"><x-icon name="paperclip" size="20" /></button>
                    </div>
                    <button type="submit" class="tg-send" id="btnSend" title="Yuborish / ovozli xabar" aria-label="Yuborish">
                        <span class="i-send"><x-icon name="send" size="20" /></span>
                        <span class="i-mic"><x-icon name="mic" size="21" /></span>
                    </button>
                </form>
            </div>
        </section>

        <aside class="tg-info-pane" id="tgInfoPane" hidden aria-label="Guruh ma'lumoti">
            <div class="tg-info-head">
                <span>Guruh ma'lumoti</span>
                <button type="button" class="tg-head-btn" id="btnCloseInfo" aria-label="Yopish"><x-icon name="x" size="18" /></button>
            </div>
            <div class="tg-info-hero">
                <div class="tg-ava xl" id="infoAva" style="--ava1:{{ $activeColor[0] }};--ava2:{{ $activeColor[1] }}">{{ $activeGroup ? mb_substr($activeGroup->name, 0, 1) : '' }}</div>
                <div class="tg-info-name" id="infoName">{{ $activeGroup?->name ?? '' }}</div>
                <div class="tg-info-sub" id="infoSub">{{ $activeSubj ? $activeSubj . ' · ' : '' }}{{ $activeMembersCount }} a'zo</div>
            </div>
            <div class="tg-info-section">
                <div class="tg-info-label">A'zolar (<span id="infoMemberCount">{{ $activeMembersCount }}</span>)</div>
                <div class="tg-members" id="tgMembersList"></div>
            </div>
        </aside>
    </div>

    <div class="tg-lightbox" id="tgLightbox" hidden>
        <button type="button" class="tg-lb-close" id="tgLbClose" aria-label="Yopish"><x-icon name="x" size="22" /></button>
        <img id="tgLbImg" alt="">
    </div>
@endif
@endsection

@push('scripts')
@if ($groups->isNotEmpty())
<script src="/assets/chat.js?v={{ @filemtime(public_path('assets/chat.js')) ?: 1 }}"></script>
@endif
@endpush
