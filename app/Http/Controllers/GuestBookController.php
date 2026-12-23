<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\GuestBook;
use Illuminate\Support\Facades\Auth; // Import untuk Auth

class GuestBookController extends Controller
{
    // Menambahkan middleware auth pada constructor
    public function __construct()
    {
        // Pastikan hanya yang login yang bisa mengakses halaman ini
        $this->middleware('auth');
    }

    public function index()
{
    // Pastikan pengguna sudah login
    if (!Auth::check()) {
        return redirect()->route('home'); // Redirect ke halaman home jika tidak login
    }

    // Menampilkan semua tamu yang sudah terdaftar
    $guests = GuestBook::all();
    
    // Set headers untuk mencegah halaman dicache
    return response()
        ->view('guestbook.index', compact('guests'))
        ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
        ->header('Pragma', 'no-cache')
        ->header('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
}

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'nope' => 'required|string|max:30',
            'jenis_kelamin' => 'required|in:Laki-laki,Perempuan',
            'alamat' => 'required|string|max:1000',
            'asal_instansi' => 'required|string|max:255',
            'keperluan' => 'required|string|max:1000',
            'bertemu' => 'required|string|max:255',
            'photo' => ['required', 'string', 'max:3000000', 'regex:/^data:image\\/jpeg;base64,/'],
        ]);

        $encodedImage = substr($validated['photo'], strlen('data:image/jpeg;base64,'));
        $image = base64_decode($encodedImage, true);
        if ($image === false || strlen($image) > 2 * 1024 * 1024) {
            return back()->withErrors(['photo' => 'Foto tidak valid atau melebihi 2 MB.'])->withInput();
        }

        $imageInfo = @getimagesizefromstring($image);
        if ($imageInfo === false || ($imageInfo['mime'] ?? null) !== 'image/jpeg') {
            return back()->withErrors(['photo' => 'Format foto harus JPEG yang valid.'])->withInput();
        }

        $imageName = (string) \\Illuminate\\Support\\Str::uuid() . '.jpg';
        $directory = storage_path('app/private/guest_photos');
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new \\RuntimeException('Unable to create private guest photo directory.');
        }
        if (file_put_contents($directory . DIRECTORY_SEPARATOR . $imageName, $image, LOCK_EX) === false) {
            throw new \\RuntimeException('Unable to store guest photo.');
        }

        try {
            GuestBook::create([
                'name' => $validated['name'],
                'nope' => $validated['nope'],
                'jenis_kelamin' => $validated['jenis_kelamin'],
                'alamat' => $validated['alamat'],
                'asal_instansi' => $validated['asal_instansi'],
                'keperluan' => $validated['keperluan'],
                'bertemu' => $validated['bertemu'],
                'photo' => 'private/guest_photos/' . $imageName,
            ]);
        } catch (\\Throwable $exception) {
            @unlink($directory . DIRECTORY_SEPARATOR . $imageName);
            throw $exception;
        }

        return redirect()->back()->with('success', 'Data tamu berhasil disimpan.');
    }
    public function getGuestByPhone(Request $request)
{
    $phone = $request->input('nope');

    // Cari tamu berdasarkan nomor telepon
    $guest = GuestBook::where('nope', $phone)->first();

    // Jika ada, kirim data tamu ke view
    if ($guest) {
        return response()->json([
            'success' => true,
            'data' => $guest
        ]);
    }

    return response()->json([
        'success' => false,
        'message' => 'Nomor telepon tidak ditemukan'
    ]);
}

}
