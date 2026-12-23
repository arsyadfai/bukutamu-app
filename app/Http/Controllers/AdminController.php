<?php

namespace App\Http\Controllers;

use App\Models\GuestBook;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash; 
use Carbon\Carbon;

class AdminController extends Controller
{
    public function index(Request $request)
    {
        $now = Carbon::now();
        $search = trim((string) $request->input('search', ''));

        $totalCount = GuestBook::count();
        $maleCount = GuestBook::where('jenis_kelamin', 'Laki-laki')->count();
        $femaleCount = GuestBook::where('jenis_kelamin', 'Perempuan')->count();

        [$weeklyLabels, $weeklyData, $monthlyStats, $months] = $this->buildVisitStats($now);

        $guestQuery = GuestBook::query();
        if ($search !== '') {
            $guestQuery->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('alamat', 'like', "%{$search}%")
                    ->orWhere('keperluan', 'like', "%{$search}%");
            });
        }

        $guests = (clone $guestQuery)->latest()->get();
        $todayGuests = (clone $guestQuery)->whereDate('created_at', $now->toDateString())->latest()->get();

        return response()
            ->view('admin.admin', compact('weeklyLabels', 'weeklyData', 'totalCount', 'maleCount', 'femaleCount', 'monthlyStats', 'months', 'guests', 'todayGuests'))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
    }

    private function buildVisitStats(Carbon $now): array
    {
        $monthStart = $now->copy()->startOfMonth();
        $monthEnd = $now->copy()->endOfMonth();
        $weekStart = $monthStart->copy()->startOfWeek(Carbon::SUNDAY);

        $weeklyLabels = [];
        $weeklyData = [];
        $weekNumber = 1;

        while ($weekStart->lte($monthEnd)) {
            $weekEnd = $weekStart->copy()->endOfWeek(Carbon::SATURDAY);
            if ($weekEnd->gt($monthEnd)) {
                $weekEnd = $monthEnd->copy();
            }

            $rangeStart = $weekStart->copy()->max($monthStart)->startOfDay();
            $rangeEnd = $weekEnd->copy()->endOfDay();

            $weeklyLabels[] = 'Minggu ' . $weekNumber;
            $weeklyData[] = GuestBook::whereBetween('created_at', [$rangeStart, $rangeEnd])->count();

            $weekStart = $weekEnd->copy()->addDay()->startOfDay();
            $weekNumber++;
        }

        $monthlyStats = [];
        $months = [];
        for ($offset = 5; $offset >= 0; $offset--) {
            $period = $now->copy()->subMonthsNoOverflow($offset);
            $start = $period->copy()->startOfMonth();
            $end = $period->copy()->endOfMonth();

            $monthlyStats[] = GuestBook::whereBetween('created_at', [$start, $end])->count();
            $months[] = $start->format('F Y');
        }

        return [$weeklyLabels, $weeklyData, $monthlyStats, $months];
    }

    public function showMaleGuests(Request $request)
    {
        // Mengambil tamu laki-laki dari database
        $maleGuests = GuestBook::where('jenis_kelamin', 'Laki-laki')->get();

        // Menambahkan header cache untuk mencegah halaman ini di-cache
        return response()
            ->view('admin.male', compact('maleGuests'))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
    }

    public function showFemaleGuests() 
    {
        $femaleGuests = GuestBook::where('jenis_kelamin', 'Perempuan')->get();

        // Menambahkan header cache untuk mencegah halaman ini di-cache
        return response()
            ->view('admin.female', compact('femaleGuests'))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
    }

    public function showMonthlyStatistics()
    {
        $now = Carbon::now();
        [$weeklyLabels, $weeklyData, $monthlyStats, $months] = $this->buildVisitStats($now);

        $maleCount = GuestBook::where('jenis_kelamin', 'Laki-laki')->count();
        $femaleCount = GuestBook::where('jenis_kelamin', 'Perempuan')->count();
        $totalCount = GuestBook::count();

        return response()
            ->view('admin.statistics', compact('weeklyLabels', 'weeklyData', 'totalCount', 'maleCount', 'femaleCount', 'monthlyStats', 'months'))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
    }

    public function destroy($id)
    {
        $guest = GuestBook::find($id);

        if ($guest) {
            // Remove either a private photo uploaded by the current flow or a legacy public photo.
            if ($guest->photo && str_starts_with($guest->photo, 'private/')) {
                $photoPath = storage_path('app/' . $guest->photo);
                if (is_file($photoPath)) {
                    unlink($photoPath);
                }
            } elseif ($guest->photo && is_file(public_path($guest->photo))) {
                unlink(public_path($guest->photo));
            }

            // Hapus data tamu dari database
            $guest->delete();

            return redirect()->route('admin.index')->with('success', 'Data tamu berhasil dihapus.');
        }

        return redirect()->route('admin.index')->with('error', 'Data tamu tidak ditemukan.');
    }

    public function edit($id)
    {
        $guest = GuestBook::find($id);
    
        if ($guest) {
            return view('admin.edit', compact('guest'));
        }
    
        return redirect()->route('admin.index')->with('error', 'Data tamu tidak ditemukan.');
    }
    
    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'alamat' => 'required|string|max:255',
            'nope' => 'required|string|max:30',
            'jenis_kelamin' => 'required|in:Laki-laki,Perempuan',
            'bertemu' => 'required|string|max:255',
            'keperluan' => 'required|string|max:1000',
            'photo' => 'nullable|image|mimes:jpg,jpeg|max:2048',
        ]);

        $guest = GuestBook::findOrFail($id);
        $guest->name = $validated['name'];
        $guest->alamat = $validated['alamat'];
        $guest->nope = $validated['nope'];
        $guest->jenis_kelamin = $validated['jenis_kelamin'];
        $guest->bertemu = $validated['bertemu'];
        $guest->keperluan = $validated['keperluan'];

        $newPhotoPath = null;
        if ($request->hasFile('photo')) {
            $newPhotoName = (string) \\Illuminate\\Support\\Str::uuid() . '.jpg';
            $newPhotoPath = $request->file('photo')->storeAs('private/guest_photos', $newPhotoName, 'local');

            if ($newPhotoPath === false) {
                return back()->withErrors(['photo' => 'Foto gagal disimpan.'])->withInput();
            }

            $guest->photo = $newPhotoPath;
        }

        try {
            $guest->save();
        } catch (\\Throwable $exception) {
            if ($newPhotoPath) {
                \\Illuminate\\Support\\Facades\\Storage::disk('local')->delete($newPhotoPath);
            }
            throw $exception;
        }

        // Remove the old image only after the database update succeeds.
        if ($newPhotoPath && $guest->getOriginal('photo') !== $newPhotoPath) {
            $oldPhotoPath = $guest->getOriginal('photo');
            if ($oldPhotoPath && str_starts_with($oldPhotoPath, 'private/')) {
                \\Illuminate\\Support\\Facades\\Storage::disk('local')->delete($oldPhotoPath);
            } elseif ($oldPhotoPath && is_file(public_path($oldPhotoPath))) {
                @unlink(public_path($oldPhotoPath));
            }
        }

        return redirect()->route('admin.index')->with('success', 'Data tamu berhasil diperbarui.');
    }

    public function settings()
    {
        return view('admin.settings'); // Tampilan untuk halaman pengaturan
    }
    
    public function updateSettings(Request $request)
    {
        // Validasi input
        $request->validate([
            'email' => 'required|email|unique:users,email,' . Auth::id(),  // Ganti validasi username menjadi email
            'current_password' => 'required|string',
            'new_password' => 'nullable|string|min:8|confirmed',  // Jika password baru diisi
        ]);
    
        $user = Auth::user();
    
        // Cek apakah password saat ini benar
        if (!Hash::check($request->current_password, $user->password)) {
            return back()->withErrors(['current_password' => 'Password saat ini tidak cocok']);
        }
    
        // Update email jika berbeda
        if ($request->email !== $user->email) {
            $user->email = $request->email;
        }
    
        // Update password jika password baru diisi
        if ($request->new_password) {
            $user->password = Hash::make($request->new_password);
        }
    
        $user->save();
    
        return back()->with('success', 'Pengaturan berhasil diperbarui');
    }    
}
