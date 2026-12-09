/**
 * Pure TypeScript rasterizer that renders touch signature strokes into a real,
 * standards-compliant PNG (`data:image/png;base64,...`) accepted by Laravel & mPDF
 * with ZERO WebView dependency.
 */

export interface StrokePoint {
  x: number;
  y: number;
}

const CRC_TABLE = (() => {
  const tbl = new Uint32Array(256);
  for (let n = 0; n < 256; n++) {
    let c = n;
    for (let k = 0; k < 8; k++) {
      c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
    }
    tbl[n] = c >>> 0;
  }
  return tbl;
})();

function crc32(bytes: Uint8Array): number {
  let c = 0xffffffff;
  for (let i = 0; i < bytes.length; i++) {
    c = CRC_TABLE[(c ^ bytes[i]) & 0xff] ^ (c >>> 8);
  }
  return (c ^ 0xffffffff) >>> 0;
}

function adler32(bytes: Uint8Array): number {
  let a = 1;
  let b = 0;
  for (let i = 0; i < bytes.length; i++) {
    a = (a + bytes[i]) % 65521;
    b = (b + a) % 65521;
  }
  return ((b << 16) | a) >>> 0;
}

function u32be(v: number): Uint8Array {
  return new Uint8Array([(v >>> 24) & 0xff, (v >>> 16) & 0xff, (v >>> 8) & 0xff, v & 0xff]);
}

function makeChunk(type: string, data: Uint8Array): Uint8Array {
  const out = new Uint8Array(12 + data.length);
  out.set(u32be(data.length), 0);
  for (let i = 0; i < 4; i++) out[4 + i] = type.charCodeAt(i);
  out.set(data, 8);
  const crc = crc32(out.subarray(4, 8 + data.length));
  out.set(u32be(crc), 8 + data.length);
  return out;
}

function zlibStore(raw: Uint8Array): Uint8Array {
  const maxBlock = 65535;
  const blocks = Math.max(1, Math.ceil(raw.length / maxBlock));
  const out = new Uint8Array(2 + raw.length + blocks * 5 + 4);
  out[0] = 0x78;
  out[1] = 0x01;
  let pos = 2;
  let offset = 0;
  for (let b = 0; b < blocks; b++) {
    const len = Math.min(maxBlock, raw.length - offset);
    const isFinal = b === blocks - 1 ? 1 : 0;
    out[pos++] = isFinal;
    out[pos++] = len & 0xff;
    out[pos++] = (len >>> 8) & 0xff;
    const nlen = (~len) & 0xffff;
    out[pos++] = nlen & 0xff;
    out[pos++] = (nlen >>> 8) & 0xff;
    out.set(raw.subarray(offset, offset + len), pos);
    pos += len;
    offset += len;
  }
  out.set(u32be(adler32(raw)), pos);
  return out;
}

const B64_CHARS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';

function toBase64(bytes: Uint8Array): string {
  let out = '';
  for (let i = 0; i < bytes.length; i += 3) {
    const b0 = bytes[i];
    const b1 = i + 1 < bytes.length ? bytes[i + 1] : 0;
    const b2 = i + 2 < bytes.length ? bytes[i + 2] : 0;
    const triplet = (b0 << 16) | (b1 << 8) | b2;
    out += B64_CHARS[(triplet >>> 18) & 0x3f];
    out += B64_CHARS[(triplet >>> 12) & 0x3f];
    out += i + 1 < bytes.length ? B64_CHARS[(triplet >>> 6) & 0x3f] : '=';
    out += i + 2 < bytes.length ? B64_CHARS[triplet & 0x3f] : '=';
  }
  return out;
}

export function renderStrokesToPngDataUri(
  strokes: StrokePoint[][],
  sourceWidth: number,
  sourceHeight: number,
  outWidth = 420,
  outHeight = 180
): string {
  const w = Math.max(60, outWidth);
  const h = Math.max(40, outHeight);
  // 1 filter byte + 4 RGBA bytes per pixel per scanline
  const rowStride = 1 + w * 4;
  const raw = new Uint8Array(h * rowStride);

  const scaleX = w / Math.max(1, sourceWidth);
  const scaleY = h / Math.max(1, sourceHeight);

  const drawDisc = (cx: number, cy: number, r = 2) => {
    const x0 = Math.max(0, Math.floor(cx - r));
    const x1 = Math.min(w - 1, Math.ceil(cx + r));
    const y0 = Math.max(0, Math.floor(cy - r));
    const y1 = Math.min(h - 1, Math.ceil(cy + r));
    const r2 = r * r;
    for (let y = y0; y <= y1; y++) {
      for (let x = x0; x <= x1; x++) {
        const dx = x - cx;
        const dy = y - cy;
        if (dx * dx + dy * dy <= r2) {
          const idx = y * rowStride + 1 + x * 4;
          // Deep slate ink (#0f172a)
          raw[idx] = 15;
          raw[idx + 1] = 23;
          raw[idx + 2] = 42;
          raw[idx + 3] = 255;
        }
      }
    }
  };

  for (const stroke of strokes) {
    if (stroke.length === 0) continue;
    if (stroke.length === 1) {
      drawDisc(stroke[0].x * scaleX, stroke[0].y * scaleY, 2.2);
      continue;
    }
    for (let i = 1; i < stroke.length; i++) {
      const x0 = stroke[i - 1].x * scaleX;
      const y0 = stroke[i - 1].y * scaleY;
      const x1 = stroke[i].x * scaleX;
      const y1 = stroke[i].y * scaleY;
      const dist = Math.hypot(x1 - x0, y1 - y0);
      const steps = Math.max(1, Math.ceil(dist * 1.5));
      for (let s = 0; s <= steps; s++) {
        const t = s / steps;
        drawDisc(x0 + (x1 - x0) * t, y0 + (y1 - y0) * t, 2.0);
      }
    }
  }

  const ihdr = new Uint8Array(13);
  ihdr.set(u32be(w), 0);
  ihdr.set(u32be(h), 4);
  ihdr[8] = 8; // bit depth
  ihdr[9] = 6; // RGBA
  ihdr[10] = 0;
  ihdr[11] = 0;
  ihdr[12] = 0;

  const sig = new Uint8Array([137, 80, 78, 71, 13, 10, 26, 10]);
  const cIHDR = makeChunk('IHDR', ihdr);
  const cIDAT = makeChunk('IDAT', zlibStore(raw));
  const cIEND = makeChunk('IEND', new Uint8Array(0));

  const png = new Uint8Array(sig.length + cIHDR.length + cIDAT.length + cIEND.length);
  let p = 0;
  png.set(sig, p);
  p += sig.length;
  png.set(cIHDR, p);
  p += cIHDR.length;
  png.set(cIDAT, p);
  p += cIDAT.length;
  png.set(cIEND, p);

  return `data:image/png;base64,${toBase64(png)}`;
}
