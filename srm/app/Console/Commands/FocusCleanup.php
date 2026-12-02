<?php

namespace App\Console\Commands;

use App\Support\DbUtil;
use App\Support\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class FocusCleanup extends Command
{
    protected $signature = 'focus:cleanup';
    protected $description = 'Eskirgan tokenlar, eski dars rasmlari va lock hodisalarini tozalash';

    public function handle(): int
    {
        DB::table('api_tokens')->where('expires_at', '<', DbUtil::nowStr())->delete();
        foreach (DB::table('centers')->get() as $c) {
            $days = (int) Settings::forCenter((int) $c->id)['photo_retention_days'];
            $cut = DbUtil::now()->subDays($days)->format('Y-m-d H:i:s');
            $old = DB::table('files')->where('center_id', $c->id)->where('purpose', 'LESSON_START_PHOTO')->where('created_at', '<', $cut)->get();
            foreach ($old as $f) {
                Storage::disk('local')->delete($f->object_key);
                DB::table('lesson_start_photos')->where('file_id', $f->id)->delete();
                DB::table('files')->where('id', $f->id)->delete();
            }
            $this->info("Markaz {$c->id}: {$old->count()} ta rasm o'chirildi");
        }
        DB::table('lock_events')->where('type', 'HEARTBEAT')->where('server_received_at', '<', DbUtil::now()->subDays(14)->format('Y-m-d H:i:s'))->delete();
        return self::SUCCESS;
    }
}
