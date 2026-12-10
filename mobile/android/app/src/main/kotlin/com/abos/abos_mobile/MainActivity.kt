package com.abos.abos_mobile

import android.content.Intent
import android.net.Uri
import android.os.Build
import android.os.CancellationSignal
import android.os.Handler
import android.os.Looper
import android.os.StatFs
import android.provider.Settings
import android.view.WindowManager
import androidx.credentials.CreateCredentialResponse
import androidx.credentials.CreatePublicKeyCredentialRequest
import androidx.credentials.CreatePublicKeyCredentialResponse
import androidx.credentials.CredentialManager
import androidx.credentials.CredentialManagerCallback
import androidx.credentials.GetCredentialRequest
import androidx.credentials.GetCredentialResponse
import androidx.credentials.GetPublicKeyCredentialOption
import androidx.credentials.PublicKeyCredential
import androidx.credentials.exceptions.CreateCredentialCancellationException
import androidx.credentials.exceptions.CreateCredentialException
import androidx.credentials.exceptions.GetCredentialCancellationException
import androidx.credentials.exceptions.GetCredentialException
import androidx.credentials.exceptions.NoCredentialException
import java.util.concurrent.Executor
import io.flutter.embedding.android.FlutterFragmentActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel

/**
 * Three questions Dart cannot answer for itself, all for the in-app update
 * (docs/Contract section 6, rule kha). See lib/core/update/apk_installer.dart
 * and storage_check.dart for the other end of each.
 */
// ⓘ FragmentActivity — the app lock's fingerprint/PIN prompt (local_auth) needs it (7 Oct 2026)
class MainActivity : FlutterFragmentActivity() {

    /** ⭐ Google / Microsoft থেকে ফেরা ([SsoReturnActivity]) — lib/core/auth/app_sso.dart শোনে */
    private var ssoChannel: MethodChannel? = null

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)

        ssoChannel = MethodChannel(flutterEngine.dartExecutor.binaryMessenger, SSO_CHANNEL)

        // ⭐ আঙুলের ছাপ (Android passkey, androidx.credentials 1.3.0) — lib/core/auth/app_passkey.dart। ⓘ আঙুল দেখে
        // Android নিজে; এখানে কেবল সার্ভারের প্রশ্নের JSON যায় আর ফোনের সই-করা উত্তরের JSON ফেরে, চাবি কখনো ফোন ছাড়ে না।
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, PASSKEY_CHANNEL)
            .setMethodCallHandler { call, result ->
                val request = call.argument<String>("requestJson")
                when {
                    request == null -> result.error("failed", "no request", null)
                    call.method == "get" -> passkeyGet(request, result)
                    call.method == "create" -> passkeyCreate(request, result)
                    else -> result.notImplemented()
                }
            }

        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, INSTALL_CHANNEL)
            .setMethodCallHandler { call, result ->
                when (call.method) {
                    // Before Android 8 the permission in the manifest was
                    // enough. From 8 it only buys the right to ask, and the
                    // person has to switch it on for this app.
                    "canInstallApks" -> result.success(
                        Build.VERSION.SDK_INT < Build.VERSION_CODES.O ||
                            packageManager.canRequestPackageInstalls()
                    )

                    // Straight to this app's own entry, not the top of
                    // Settings: a rep should not have to find themselves in a
                    // list of every app on the phone.
                    "openInstallSettings" -> {
                        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
                            startActivity(
                                Intent(
                                    Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES,
                                    Uri.parse("package:$packageName")
                                )
                            )
                        }
                        result.success(null)
                    }

                    else -> result.notImplemented()
                }
            }

        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, STORAGE_CHANNEL)
            .setMethodCallHandler { call, result ->
                when (call.method) {
                    // Where the download lands: the app's own cache
                    // directory. Asked before the download starts, not
                    // discovered when it fails part way with the phone full.
                    "freeBytes" -> try {
                        result.success(StatFs(cacheDir.path).availableBytes)
                    } catch (error: Exception) {
                        result.error("STATFS", error.message, null)
                    }

                    else -> result.notImplemented()
                }
            }

        // ⭐ Screens out of screenshots and the recent-apps preview — the
        // owner's switch, mobile.secure_screens (coordinator's app audit,
        // 7 Oct 2026). lib/core/privacy/phone_privacy.dart turns it on at
        // start and follows /me after.
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, SECURE_CHANNEL)
            .setMethodCallHandler { call, result ->
                when (call.method) {
                    "set" -> {
                        val on = call.argument<Boolean>("on") ?: true
                        runOnUiThread {
                            if (on) {
                                window.addFlags(WindowManager.LayoutParams.FLAG_SECURE)
                            } else {
                                window.clearFlags(WindowManager.LayoutParams.FLAG_SECURE)
                            }
                            result.success(null)
                        }
                    }

                    else -> result.notImplemented()
                }
            }
    }

    /** Credential Manager-এর উত্তর মূল থ্রেডে — MethodChannel-এর উত্তর কেবল সেখান থেকে দেওয়া যায় */
    private val onMain = Executor { Handler(Looper.getMainLooper()).post(it) }

    private fun passkeyGet(request: String, answer: MethodChannel.Result) {
        CredentialManager.create(this).getCredentialAsync(
            this,
            GetCredentialRequest(listOf(GetPublicKeyCredentialOption(request))),
            CancellationSignal(),
            onMain,
            object : CredentialManagerCallback<GetCredentialResponse, GetCredentialException> {
                override fun onResult(result: GetCredentialResponse) {
                    val credential = result.credential
                    if (credential is PublicKeyCredential) {
                        answer.success(credential.authenticationResponseJson)
                    } else {
                        answer.error("failed", "not a passkey", null)
                    }
                }

                override fun onError(e: GetCredentialException) {
                    val code = when (e) {
                        is GetCredentialCancellationException -> "cancelled"
                        is NoCredentialException -> "none"
                        else -> "failed"
                    }
                    answer.error(code, e.type, null)
                }
            },
        )
    }

    private fun passkeyCreate(request: String, answer: MethodChannel.Result) {
        CredentialManager.create(this).createCredentialAsync(
            this,
            CreatePublicKeyCredentialRequest(request),
            CancellationSignal(),
            onMain,
            object : CredentialManagerCallback<CreateCredentialResponse, CreateCredentialException> {
                override fun onResult(result: CreateCredentialResponse) {
                    if (result is CreatePublicKeyCredentialResponse) {
                        answer.success(result.registrationResponseJson)
                    } else {
                        answer.error("failed", "not a passkey", null)
                    }
                }

                override fun onError(e: CreateCredentialException) {
                    val code = if (e is CreateCredentialCancellationException) "cancelled" else "failed"
                    answer.error(code, e.type, null)
                }
            },
        )
    }

    /**
     * ⭐ ফেরার ঠিকানা চলমান অ্যাপে পৌঁছায় এখানে (singleTop)। ⓘ ঠিকানাটা কেবল Dart-এ যায়; Dart মিলিয়ে দেখে
     * এটা তার নিজের শুরু করা যাত্রার কিনা। নিজের যাত্রা না হলে কিছুই করে না।
     */
    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        val back = intent.data ?: return
        if (back.scheme == SSO_SCHEME) {
            ssoChannel?.invokeMethod("returned", back.toString())
        }
    }

    companion object {
        /** সার্ভারের SingleSignOn::APP_SCHEME-এর সাথে এক; `_` URI scheme-এ চলে না, তাই applicationId থেকে আলাদা */
        const val SSO_SCHEME = "com.abos.abosmobile"
        private const val SSO_CHANNEL = "com.abos.abos_mobile/sso"
        private const val PASSKEY_CHANNEL = "com.abos.abos_mobile/passkey"
        private const val SECURE_CHANNEL = "com.abos.abos_mobile/secure"
        private const val INSTALL_CHANNEL = "com.abos.abos_mobile/install"
        private const val STORAGE_CHANNEL = "com.abos.abos_mobile/storage"
    }
}
