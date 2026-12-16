extends RefCounted
## The game's words in Indonesian. The website opens the game with `?lang=id`
## (or `-- --lang=id` on desktop); English is the source language.
##
## Labels and buttons translate their text by themselves (Godot's auto
## translation); text built with % goes through tr() on its template first.
## What people say comes from the map ("line_id", "walker_lines_id").

const ID := {
	# title, HUD, end screen
	"Start": "Mulai",
	"Slides: %s": "Slide: %s",
	"Find the %d computers in the %s (your radar shows them). Clear them all and the %s opens for the boss.":
		"Temukan %d komputer di %s (radar menunjukkan letaknya). Selesaikan semuanya, lalu %s terbuka untuk melawan boss.",
	"Playing the sample slides. Upload your own on the SlideQuest website.":
		"Memainkan slide contoh. Unggah slide-mu sendiri di website SlideQuest.",
	"Loading your slides...": "Memuat slide kamu...",
	"Welcome back, %s! %d of %d computers are done already.": "Selamat datang lagi, %s! %d dari %d komputer sudah selesai.",
	"Welcome back! %d computers left. Your radar shows where.": "Selamat datang lagi! Sisa %d komputer. Radar menunjukkan letaknya.",
	"Good luck, %s! Your result goes to your history.": "Semoga berhasil, %s! Hasilnya masuk ke riwayat kamu.",
	"Practice: only the questions from the slides you missed. Good luck, %s!":
		"Latihan: hanya soal dari slide yang kamu salah. Semangat, %s!",
	"This game could not be loaded (it may be finished already), so the sample slides are used.":
		"Game ini tidak bisa dimuat (mungkin sudah selesai), jadi slide contoh yang dipakai.",
	"Today's slides: %s. Talk to the people here, or follow the yellow dots on your radar.":
		"Slide hari ini: %s. Ngobrol dengan orang-orang di sini, atau ikuti titik kuning di radar.",
	"WASD / click: move    E: use or talk    M: map": "WASD / klik: jalan    E: pakai / ngobrol    M: peta",
	"Map (M)": "Peta (M)",
	"Map": "Peta",
	"Computers %d / %d": "Komputer %d / %d",
	"%s open: beat the boss!": "%s terbuka: kalahkan boss!",
	"Exam passed!": "Ujian lulus!",
	"%d of %d right across the whole building": "%d dari %d benar di seluruh gedung",
	"Saving your result...": "Menyimpan hasilmu...",
	"Saved to your history.": "Tersimpan di riwayat.",
	"This result is already in your history.": "Hasil ini sudah ada di riwayat kamu.",
	"The website did not accept this result.": "Website tidak menerima hasil ini.",
	"Try again": "Coba lagi",
	"This game is already finished or too old, so the sample slides are used. Start a new game from the deck.":
		"Game ini sudah selesai atau terlalu lama, jadi slide contoh yang dipakai. Mulai game baru dari materinya.",
	"See my result": "Lihat hasilku",
	"Play again": "Main lagi",
	"Could not save the result to the website. Check the connection.":
		"Hasil tidak bisa disimpan ke website. Cek koneksi internet.",
	"1 computer left. Your radar shows where.": "Tinggal 1 komputer. Radar menunjukkan letaknya.",
	"%d computers left. Your radar shows where.": "Tinggal %d komputer. Radar menunjukkan letaknya.",
	"All computers done! The %s is open. Go beat the boss.": "Semua komputer selesai! %s sudah terbuka. Ayo kalahkan boss.",
	"Final exam": "Ujian akhir",
	"Use": "Pakai",
	"Music": "Musik",
	# the window a computer opens
	"%d of %d right": "%d dari %d benar",
	"Review these slides:": "Pelajari lagi slide ini:",
	"  %s  -  see slide %d": "  %s  -  lihat slide %d",
	"  ...and %d more": "  ...dan %d lagi",
	"Continue": "Lanjut",
	# game modes
	"Pick the right answer.": "Pilih jawaban yang benar.",
	"Right answers hit the boss, wrong ones cost a heart. %d in a row: double damage.":
		"Jawaban benar menyerang boss, yang salah mengurangi nyawa. %d benar berturut-turut: serangan ganda.",
	"Question %d of %d": "Soal %d dari %d",
	"Correct!": "Benar!",
	"Hit!": "Kena!",
	"Special attack! Double damage.": "Serangan spesial! Damage ganda.",
	"Not quite. Answer: %s  -  see slide %d": "Belum tepat. Jawabannya: %s  -  lihat slide %d",
	"Next": "Berikutnya",
	"Finish": "Selesai",
	"Boss defeated!": "Boss dikalahkan!",
	"The boss wins this time. Review the slides, then try again.": "Kali ini boss menang. Pelajari slidenya, lalu coba lagi.",
	"Come back to this computer when you are ready.": "Kembali ke komputer ini kalau sudah siap.",
	"Leave (Esc)": "Keluar (Esc)",
	"Out of hearts. Review the slides below and try again.": "Nyawa habis. Pelajari slide di bawah lalu coba lagi.",
	"The boss is still standing. Review the slides below.": "Boss masih berdiri. Pelajari slide di bawah.",
	"Tap a term, then its definition. Wrong pairs cost %d seconds.":
		"Ketuk sebuah istilah, lalu definisinya. Pasangan salah mengurangi %d detik.",
	"Time's up!": "Waktu habis!",
	"Tap two steps to swap them. When the order looks right, press Check.":
		"Ketuk dua langkah untuk menukarnya. Kalau urutannya sudah benar, tekan Cek.",
	"Check": "Cek",
	"Put in order: %s": "Urutkan: %s",
	"Sequence %d of %d": "Urutan %d dari %d",
	"%d of %d in the right place. Keep swapping.": "%d dari %d sudah di tempat yang benar. Terus tukar.",
	"In order after 1 swap!": "Urut setelah 1 kali tukar!",
	"In order after %d swaps!": "Urut setelah %d kali tukar!",
	"Send each card to the right bin before it lands. Keys 1-%d work too.":
		"Masukkan setiap kartu ke kotak yang benar sebelum jatuh. Tombol 1-%d juga bisa.",
	"Card %d of %d": "Kartu %d dari %d",
	"Right: %s": "Benar: %s",
	"Too slow!": "Terlambat!",
	"Wrong bin.": "Kotak salah.",
	"%s It goes in %s.": "%s Seharusnya masuk %s.",
	"Which term fits this definition?": "Istilah mana yang cocok dengan definisi ini?",
	# map and radar
	"Campus map  -  %s": "Peta  -  %s",
	"Tap, M or Esc to close  ·  left / right: other floors": "Ketuk, M atau Esc untuk menutup  ·  kiri / kanan: lantai lain",
	"Computer to use": "Komputer belum dikerjakan",
	"Done": "Selesai",
	"Boss room": "Ruang boss",
	"Locked": "Terkunci",
	"You": "Kamu",
	"(you)": "(kamu)",
	# maps, floors, rooms and people
	"Computer Science Building": "Gedung Ilmu Komputer",
	"Orbital Research Station": "Stasiun Riset Orbit",
	"Ground floor": "Lantai dasar",
	"Second floor": "Lantai dua",
	"Third floor": "Lantai tiga",
	"Research Station": "Stasiun Riset",
	"Atrium": "Atrium",
	"Lobby": "Lobi",
	"Library": "Perpustakaan",
	"Reading Nook": "Pojok Baca",
	"Cafe": "Kafe",
	"Lounge": "Ruang Santai",
	"Gallery": "Galeri",
	"Computer Lab": "Lab Komputer",
	"Classroom": "Ruang Kelas",
	"Corridor": "Koridor",
	"Terrace": "Teras",
	"Study Room": "Ruang Belajar",
	"Exam Hall": "Ruang Ujian",
	"Sky Gallery": "Galeri Atas",
	"Server Room": "Ruang Server",
	"Roof Garden": "Taman Atap",
	"Bio Lab": "Lab Biologi",
	"Reactor Core": "Inti Reaktor",
	"Control Room": "Ruang Kontrol",
	"Main Hall": "Aula Utama",
	"Chem Lab": "Lab Kimia",
	"Mess Hall": "Ruang Makan",
	"Crew Quarters": "Kamar Kru",
	"Storage": "Gudang",
	"Receptionist": "Resepsionis",
	"Librarian": "Pustakawan",
	"Student": "Mahasiswa",
	"IT Staff": "Staf IT",
	"Barista": "Barista",
	"Professor": "Profesor",
	"Station Guide": "Pemandu Stasiun",
	"Lab Assistant": "Asisten Lab",
	"Engineer": "Teknisi",
	"Chef": "Koki",
	"Intern": "Anak Magang",
	"Central Library": "Perpustakaan Pusat",
	"Mezzanine": "Mezanin",
	"Book Stacks": "Rak Buku",
	"Reading Hall": "Aula Baca",
	"Media Lab": "Lab Media",
	"Entrance Hall": "Aula Masuk",
	"Study Rooms": "Ruang Diskusi",
	"Digital Archive": "Arsip Digital",
	"Rare Books Room": "Ruang Buku Langka",
	"Roof Terrace": "Teras Atap",
	"Front Desk": "Petugas Depan",
	"Tutor": "Tutor",
	"Archivist": "Arsiparis",
}


## Switch the game to `lang` ("id" or "en").
static func setup(lang: String) -> void:
	if lang == "id":
		var translation := Translation.new()
		translation.locale = "id"
		for key in ID:
			translation.add_message(key, ID[key])
		TranslationServer.add_translation(translation)
	TranslationServer.set_locale(lang if lang == "id" else "en")


static func is_indonesian() -> bool:
	return TranslationServer.get_locale().begins_with("id")
