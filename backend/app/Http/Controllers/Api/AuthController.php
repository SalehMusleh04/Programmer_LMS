<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\InstructorApplication;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|email|unique:users',
            'phone'    => 'nullable|string|max:20|unique:users',
            'password' => 'required|string|min:8|confirmed',
            'role'     => 'required|in:student,instructor',
            // instructor only
            'specialization'   => 'required_if:role,instructor|string|nullable',
            'experience_years' => 'required_if:role,instructor|integer|nullable',
            'github_url' => [
            'required_if:role,instructor', 'nullable', 'url',
            'regex:/^https:\/\/(www\.)?github\.com\/[A-Za-z0-9-]+\/?$/',
            ],
            
            'portfolio_url' => ['nullable', 'url', 'starts_with:https://'],
            'cv_file'          => 'required_if:role,instructor|file|mimes:pdf|max:5120',
            ], [
            'github_url.regex' => 'Please enter a valid GitHub profile link, e.g. https://github.com/username',
            ]);
        

        $user = DB::transaction(function () use ($data, $request) {
            $user = new User([
                'name'     => $data['name'],
                'email'    => $data['email'],
                'phone'    => $data['phone'] ?? null,
                'password' => Hash::make($data['password']),
            ]);
            // role & status are not fillable, set them manually
            $user->role   = $data['role'];
            $user->status = $data['role'] === 'instructor' ? 'pending' : 'active';
            $user->save();

            if ($data['role'] === 'instructor') {
                InstructorApplication::create([
                    'user_id'          => $user->id,
                    'specialization'   => $data['specialization'],
                    'experience_years' => $data['experience_years'],
                    'github_url'       => $data['github_url'] ?? null,
                    'portfolio_url'    => $data['portfolio_url'] ?? null,
                    'cv_file'          => $request->file('cv_file')->store('cvs', 'local'), // private: no public URL
                ]);
            }
            return $user;
        });

        $token = $user->createToken('auth')->plainTextToken;

        return response()->json(['user' => $user, 'token' => $token], 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email'    => 'required|email',
            'password' => 'required',
        ]);

        $user = User::where('email', $data['email'])->first();

        if (!$user || !Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'Invalid credentials']);
        }

        if ($user->role === 'admin') {
            throw ValidationException::withMessages(['email' => 'Invalid credentials']);
        }
        if ($user->status === 'banned') {
            return response()->json(['message' => 'Account banned'], 403);
        }

        $token = $user->createToken('auth')->plainTextToken;

        return response()->json(['user' => $user, 'token' => $token]);
    }


    

    public function adminLogin(Request $request)
{
    $data = $request->validate([
        'email'    => 'required|email',
        'password' => 'required',
    ]);

    $user = User::where('email', $data['email'])->where('role', 'admin')->first();

    if (!$user || !Hash::check($data['password'], $user->password)) {
        throw ValidationException::withMessages(['email' => 'Invalid credentials']);
    }

    if ($user->status === 'banned') {
        return response()->json(['message' => 'Account banned'], 403);
    }

    $token = $user->createToken('admin')->plainTextToken;
    return response()->json(['user' => $user, 'token' => $token]);
}

    public function me(Request $request)
    {
        return response()->json($request->user());
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['message' => 'Logged out']);
    }
}