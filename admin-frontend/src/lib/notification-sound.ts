let audioUnlocked = false;

function createBeepWav(): string {
  const sampleRate = 8000;
  const duration = 0.15;
  const freq1 = 880;
  const freq2 = 1175;
  const samples1 = Math.floor(sampleRate * duration);
  const gap = Math.floor(sampleRate * 0.05);
  const samples2 = Math.floor(sampleRate * duration);
  const totalSamples = samples1 + gap + samples2;
  const dataSize = totalSamples;
  const fileSize = 44 + dataSize;

  const buffer = new ArrayBuffer(fileSize);
  const view = new DataView(buffer);

  function writeStr(offset: number, str: string) {
    for (let i = 0; i < str.length; i++) {
      view.setUint8(offset + i, str.charCodeAt(i));
    }
  }

  writeStr(0, 'RIFF');
  view.setUint32(4, fileSize - 8, true);
  writeStr(8, 'WAVE');
  writeStr(12, 'fmt ');
  view.setUint32(16, 16, true);
  view.setUint16(20, 1, true);
  view.setUint16(22, 1, true);
  view.setUint32(24, sampleRate, true);
  view.setUint32(28, sampleRate, true);
  view.setUint16(32, 1, true);
  view.setUint16(34, 8, true);
  writeStr(36, 'data');
  view.setUint32(40, dataSize, true);

  let offset = 44;
  for (let i = 0; i < samples1; i++) {
    const t = i / sampleRate;
    const envelope = Math.exp(-t * 15);
    const val = Math.sin(2 * Math.PI * freq1 * t) * envelope * 0.4;
    view.setUint8(offset++, Math.floor((val + 1) * 127.5));
  }
  for (let i = 0; i < gap; i++) {
    view.setUint8(offset++, 128);
  }
  for (let i = 0; i < samples2; i++) {
    const t = i / sampleRate;
    const envelope = Math.exp(-t * 12);
    const val = Math.sin(2 * Math.PI * freq2 * t) * envelope * 0.4;
    view.setUint8(offset++, Math.floor((val + 1) * 127.5));
  }

  const bytes = new Uint8Array(buffer);
  let binary = '';
  for (let i = 0; i < bytes.length; i++) {
    binary += String.fromCharCode(bytes[i]);
  }
  return 'data:audio/wav;base64,' + btoa(binary);
}

let cachedAudio: HTMLAudioElement | null = null;

function getAudio(): HTMLAudioElement {
  if (!cachedAudio) {
    cachedAudio = new Audio(createBeepWav());
    cachedAudio.volume = 0.6;
  }
  return cachedAudio;
}

function unlockAudio() {
  if (audioUnlocked) return;
  const a = getAudio();
  const p = a.play();
  if (p) {
    p.then(() => { a.pause(); a.currentTime = 0; audioUnlocked = true; }).catch(() => {});
  }
}

if (typeof document !== 'undefined') {
  const events = ['click', 'touchstart', 'keydown'];
  const handler = () => {
    unlockAudio();
    events.forEach(e => document.removeEventListener(e, handler));
  };
  events.forEach(e => document.addEventListener(e, handler, { once: false }));
}

export function playNotificationSound() {
  try {
    const a = getAudio();
    a.currentTime = 0;
    const p = a.play();
    if (p) p.catch(() => {});
  } catch (e) {
    // silent fail
  }
}

let lastPlayTime = 0;
const MIN_INTERVAL = 2000;

export function playNotificationSoundThrottled() {
  const now = Date.now();
  if (now - lastPlayTime < MIN_INTERVAL) return;
  lastPlayTime = now;
  playNotificationSound();
}
