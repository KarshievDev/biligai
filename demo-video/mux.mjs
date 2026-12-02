// 4-qadam: build/video.mp4 + build/mix.wav -> BiligAI-demo.mp4 (H.264 + AAC, -14 LUFS)
import ffmpegPath from 'ffmpeg-static';
import { execFileSync } from 'node:child_process';

execFileSync(ffmpegPath, [
  '-y', '-loglevel', 'error',
  '-i', 'build/video.mp4', '-i', 'build/mix.wav',
  '-map', '0:v:0', '-map', '1:a:0',
  '-c:v', 'copy',
  '-af', 'loudnorm=I=-14:TP=-1.5:LRA=11',
  '-c:a', 'aac', '-b:a', '192k', '-ar', '48000',
  '-shortest', '-movflags', '+faststart',
  'BiligAI-demo.mp4',
], { stdio: 'inherit' });
console.log('Tayyor: BiligAI-demo.mp4');
