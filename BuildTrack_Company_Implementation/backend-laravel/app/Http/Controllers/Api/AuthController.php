<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate(['name'=>'required|string|max:120','email'=>'required|email:rfc,dns|max:190|unique:users,email','password'=>'required|string|min:12|confirmed']);
        // Public registration is deliberately restricted: never accept an admin role from the client.
        $user = User::create(['company_id'=>1,'name'=>$data['name'],'email'=>strtolower($data['email']),'password'=>$data['password'],'role'=>'Project Manager']);
        return response()->json(['user'=>$user->only('id','company_id','name','email','role'),'token'=>$user->createToken('buildtrack-client')->plainTextToken], 201);
    }
    public function login(Request $request)
    {
        $data = $request->validate(['email'=>'required|email','password'=>'required|string']);
        $user = User::where('email', strtolower($data['email']))->first();
        if (!$user || !Hash::check($data['password'], $user->password)) throw ValidationException::withMessages(['email'=>['Invalid credentials.']]);
        return response()->json(['user'=>$user->only('id','company_id','name','email','role'),'token'=>$user->createToken('buildtrack-client')->plainTextToken]);
    }
    public function logout(Request $request) { $request->user()->currentAccessToken()?->delete(); return response()->json(['message'=>'Logged out']); }
    public function me(Request $request) { return response()->json($request->user()->only('id','company_id','name','email','role')); }
}
