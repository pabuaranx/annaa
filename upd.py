import re
import requests
import os

# ================== CONFIG - EDIT DISINI ==================
SOURCE_URL = "http://liveloveyou.my.id/6b2a2135/lv.txt"
OUTPUT_FILE = "pl/rama2"

NEW_LOGO_DEFAULT = "https://i.ytimg.com/vi/X0nSArXZS3Y/maxresdefault.jpg"
LOGO_SIARAN_LAIN = "https://raw.githubusercontent.com/pabuaranx/annaa/refs/heads/main/ev-kecil.webp"
NAMA_JADI_KAPITAL = True
REMOVE_TEXTS = ["Gvision TV"]

LOGO_TARGETS = [
    "https://wsrv.nl/?url=https%3A%2F%2Fi.ibb.co.com%2FrGySkbHm%2F20260806-155101.png",
    "https://i.ibb.co.com/d15rKps/20260701-044822.jpg",
    "https://i.ibb.co.com/LXD7m275/20260730-120141.jpg",
    "https://wsrv.nl/?url=https%3A%2F%2Fi.ibb.co.com%2F",
    "https://i.ibb.co.com/",
]

SATU_KATEGORI = "LIVE EVENT"
DONASI_EXTINF = '#EXTINF:-1 tvg-id="" tvg-name="Donasi ++" tvg-logo="https://static.vecteezy.com/system/resources/previews/054/224/335/non_2x/charity-icon-colored-outline-icon-style-hand-giving-money-icon-related-to-donation-and-charity-donation-elements-illustration-vector.jpg" group-title="LIVE EVENT",Donasi ++'
DONASI_URL = 'https://github.com/rohmanabdu/cloudd/raw/refs/heads/main/awal.mp4'
# ==========================================================

def clean_base_url(url):
    url = re.sub(r'[&?]bg=[A-Fa-f0-9]{3,8}', '', url, flags=re.I)
    return url.strip()

def replace_all_color_variants(playlist, old_base, new_logo):
    old_base = clean_base_url(old_base)
    if not old_base:
        return playlist
    pattern = re.escape(old_base) + r'(?:[&?]bg=[A-Fa-f0-9]{3,8})?'
    matches = re.findall(pattern, playlist, flags=re.I)
    if matches:
        print(f"[GANTI] {old_base[:60]}... -> {len(set(matches))} varian warna ditemukan")
    playlist = re.sub(pattern, new_logo, playlist, flags=re.I)
    return playlist

def main():
    print("=" * 60)
    print("Assalamualaikum")
    try:
        headers = {
            "User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36",
            "Accept": "text/plain,*/*"
        }
        r = requests.get(SOURCE_URL, headers=headers, timeout=30, allow_redirects=True)
        if r.status_code != 200:
            raise Exception(f"HTTP Code: {r.status_code}")
        playlist = r.text
        if not playlist.strip():
            raise Exception("Playlist kosong")
    except Exception as e:
        print(f"GAGAL ambil playlist: {e}")
        return

    print(f"Awal: {len(playlist)} char, {len(playlist.splitlines())} baris")

    # 1. HAPUS TEKS
    for txt in REMOVE_TEXTS:
        playlist = playlist.replace(txt, "")

    # 2. BERSIHKAN TANDA |
    playlist = playlist.replace("| ", "").replace(" |", "")

    # 3. GANTI LOGO LAMA
    print("\n--- Mulai ganti logo lama ---")
    for target in LOGO_TARGETS:
        playlist = replace_all_color_variants(playlist, target, NEW_LOGO_DEFAULT)

    # 4. CLEANUP bg
    playlist = re.sub(r'[&?]bg=[A-Fa-f0-9]{3,8}', '', playlist, flags=re.I)

    # 4B. SEMUA LOGO LAIN -> 1 LOGO
    if LOGO_SIARAN_LAIN:
        print("\n--- Ganti semua logo siaran lain jadi 1 logo ---")
        jumlah = [0]
        def ganti_logo(m):
            logo_lama = m.group(1).strip()
            if logo_lama == NEW_LOGO_DEFAULT:
                return m.group(0)
            jumlah[0] += 1
            return f'tvg-logo="{LOGO_SIARAN_LAIN}"'
        playlist = re.sub(r'tvg-logo="([^"]*)"', ganti_logo, playlist, flags=re.I)
        print(f"mantap - {jumlah[0]} logo diganti")

    # 4C. KATEGORI + NAMA KAPITAL
    print(f"\n--- Ubah kategori jadi: {SATU_KATEGORI} + Nama Kapital ---")
    lines_tmp = playlist.splitlines()
    jumlah_diubah = 0
    jumlah_kapital = 0
    for i, line in enumerate(lines_tmp):
        line = line.strip()
        if line.startswith('#EXTINF'):
            line_awal = line
            if re.search(r'group-title="[^"]*"', line):
                line = re.sub(r'group-title="[^"]*"', f'group-title="{SATU_KATEGORI}"', line)
            else:
                pos = line.rfind(',')
                if pos != -1:
                    line = line[:pos] + f' group-title="{SATU_KATEGORI}"' + line[pos:]
                else:
                    line += f' group-title="{SATU_KATEGORI}"'

            if NAMA_JADI_KAPITAL:
                mn = re.search(r'tvg-name="([^"]*)"', line, flags=re.I)
                if mn:
                    nama_lama = mn.group(1)
                    nama_baru = nama_lama.upper()
                    if nama_baru != nama_lama:
                        line = line.replace(f'tvg-name="{nama_lama}"', f'tvg-name="{nama_baru}"')
                        jumlah_kapital += 1
                pos_koma = line.rfind(',')
                if pos_koma != -1:
                    nama_channel = line[pos_koma+1:].strip()
                    if nama_channel != "" and nama_channel != "Donasi ++":
                        nama_baru2 = nama_channel.upper()
                        if nama_baru2 != nama_channel:
                            line = line[:pos_koma+1] + nama_baru2
                            jumlah_kapital += 1
            if line != line_awal:
                jumlah_diubah += 1
            lines_tmp[i] = line
    playlist = "\n".join(lines_tmp)
    print(f"Kategori diubah: {jumlah_diubah} channel -> {SATU_KATEGORI}")
    print(f"Nama diubah jadi kapital: {jumlah_kapital} nama")

    # 5. RAPIKAN
    cleaned = [l.rstrip() for l in playlist.splitlines() if l.rstrip() != ""]
    playlist = "\n".join(cleaned) + "\n"
    if not playlist.strip().startswith("#EXTM3U"):
        playlist = "#EXTM3U\n" + playlist

    # 5B. TAMBAH DONASI DI AWAL
    print("--- Tambah Donasi di paling awal ---")
    if 'Donasi ++' not in playlist:
        lines_final = playlist.splitlines()
        header = lines_final.pop(0)
        playlist = header + "\n" + DONASI_EXTINF + "\n" + DONASI_URL + "\n" + "\n".join(lines_final) + "\n"
        print("Donasi ++ ditambahkan di urutan No.1")
    else:
        print("Donasi ++ sudah ada, tidak ditambahkan lagi (anti-dobel)")

    # 6. SIMPAN
    os.makedirs(os.path.dirname(OUTPUT_FILE) or ".", exist_ok=True)
    with open(OUTPUT_FILE, "w", encoding="utf-8") as f:
        f.write(playlist)

    print("=" * 60)
    print(f"SELESAI Total baris akhir: {len(playlist.splitlines())}")

if __name__ == "__main__":
    main()
