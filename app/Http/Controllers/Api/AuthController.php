<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Register pengguna SIAPEL.
     *
     * Kontrak registrasi disesuaikan dengan delapan field
     * formulir SIAPEL Android.
     */
    public function register(Request $request): JsonResponse
    {
        $wilayah = [
            'Blimbing' => [
                'Blimbing',
                'Balearjosari',
                'Arjosari',
                'Purwodadi',
                'Polowijen',
                'Pandanwangi',
                'Purwantoro',
                'Bunulrejo',
                'Kesatrian',
                'Polehan',
                'Jodipan',
            ],
            'Kedungkandang' => [
                'Kotalama',
                'Mergosono',
                'Bumiayu',
                'Wonokoyo',
                'Buring',
                'Kedungkandang',
                'Lesanpuro',
                'Sawojajar',
                'Madyopuro',
                'Cemorokandang',
                'Arjowinangun',
                'Tlogowaru',
            ],
            'Klojen' => [
                'Klojen',
                'Rampal Celaket',
                'Samaan',
                'Kiduldalem',
                'Sukoharjo',
                'Kasin',
                'Oro-oro Dowo',
                'Bareng',
                'Gading Kasri',
                'Penanggungan',
                'Kauman',
            ],
            'Lowokwaru' => [
                'Tasikmadu',
                'Tunggulwulung',
                'Merjosari',
                'Tlogomas',
                'Dinoyo',
                'Sumbersari',
                'Ketawanggede',
                'Jatimulyo',
                'Tunjungsekar',
                'Mojolangu',
                'Tulusrejo',
                'Lowokwaru',
            ],
            'Sukun' => [
                'Ciptomulyo',
                'Gadang',
                'Bandungrejosari',
                'Sukun',
                'Tanjungrejo',
                'Pisangcandi',
                'Bandulan',
                'Karangbesuki',
                'Mulyorejo',
                'Bakalan Krajan',
                'Kebonsari',
            ],
        ];

        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                'string',
                'max:60',
                'regex:/^\p{L}[\p{L}\s\'-]*\s+\p{L}[\p{L}\s\'-]*$/u',
            ],
            'nik' => [
                'required',
                'string',
                'regex:/^[0-9]{16}$/',
                Rule::unique('profiles', 'nik'),
            ],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
            ],
            'whatsapp' => [
                'required',
                'string',
                'regex:/^[0-9]+$/',
                'max:20',
            ],
            'kecamatan' => [
                'required',
                'string',
                Rule::in(array_keys($wilayah)),
            ],
            'kelurahan' => [
                'required',
                'string',
                function ($attribute, $value, $fail) use (
                    $request,
                    $wilayah
                ) {
                    $kecamatan = $request->input('kecamatan');

                    if (
                        !is_string($kecamatan) ||
                        !isset($wilayah[$kecamatan]) ||
                        !in_array(
                            $value,
                            $wilayah[$kecamatan],
                            true
                        )
                    ) {
                        $fail(
                            'Kelurahan tidak sesuai dengan kecamatan yang dipilih.'
                        );
                    }
                },
            ],
            'password' => [
                'required',
                'string',
                'min:8',
                'confirmed',
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validasi registrasi gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);

            Profile::create([
                'user_id' => $user->id,
                'full_name' => $user->name,
                'nik' => $data['nik'],
                'whatsapp' => $data['whatsapp'],
                'kecamatan' => $data['kecamatan'],
                'kelurahan' => $data['kelurahan'],
            ]);

            return $user;
        });

        $token = $user->createToken('siapel-android')->plainTextToken;

        return response()->json([
            'message' => 'Registrasi berhasil.',
            'user' => $user->load('profile'),
            'token_type' => 'Bearer',
            'access_token' => $token,
        ], 201);
    }

    /**
     * Login pengguna SIAPEL.
     */
    public function login(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validasi login gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $credentials = $validator->validated();

        $key = 'siapel-login:' . hash(
            'sha256',
            mb_strtolower($credentials['email']) . '|' . $request->ip()
        );

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json([
                'message' => 'Terlalu banyak percobaan login. Coba lagi nanti.',
                'retry_after' => RateLimiter::availableIn($key),
            ], 429);
        }

        $user = User::where('email', $credentials['email'])->first();

        if (!$user || !Hash::check($credentials['password'], $user->password)) {
            RateLimiter::hit($key, 60);

            return response()->json([
                'message' => 'Email atau password salah.',
            ], 401);
        }

        RateLimiter::clear($key);

        $token = $user->createToken('siapel-android')->plainTextToken;

        return response()->json([
            'message' => 'Login berhasil.',
            'user' => $user->load('profile'),
            'token_type' => 'Bearer',
            'access_token' => $token,
        ]);
    }

    /**
     * Mengambil data pengguna yang sedang login.
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $request->user()->load('profile'),
        ]);
    }

    /**
     * Logout dan mencabut token yang sedang digunakan.
     */
    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();

        if ($token) {
            $token->delete();
        }

        return response()->json([
            'message' => 'Logout berhasil.',
        ]);
    }
}
