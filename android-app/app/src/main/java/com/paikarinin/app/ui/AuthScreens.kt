package com.paikarinin.app.ui

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.consumeWindowInsets
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Checkbox
import androidx.compose.material3.CheckboxDefaults
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import com.paikarinin.app.Api
import com.paikarinin.app.AppState
import com.paikarinin.app.R
import kotlinx.coroutines.launch

@Composable
fun LoginScreen(onDone: () -> Unit, onRegister: () -> Unit, onSkip: () -> Unit) {
    var email by remember { mutableStateOf("") }
    var password by remember { mutableStateOf("") }
    var loading by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    var info by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()

    Column(Modifier.fillMaxSize().background(Ground).imePadding().navigationBarsPadding().verticalScroll(rememberScrollState())) {
        Box(
            Modifier.fillMaxWidth().height(220.dp).background(Maroon, RoundedCornerShape(bottomStart = 32.dp, bottomEnd = 32.dp)),
            contentAlignment = Alignment.Center,
        ) {
            Box(Modifier.background(Color.White, RoundedCornerShape(16.dp)).padding(horizontal = 16.dp, vertical = 12.dp)) {
                Image(painterResource(R.drawable.logo), contentDescription = "পাইকারী নিন লোগো", modifier = Modifier.width(230.dp))
            }
        }
        Column(Modifier.padding(24.dp), verticalArrangement = Arrangement.spacedBy(14.dp)) {
            Text("স্বাগতম! লগইন করুন", style = MaterialTheme.typography.headlineSmall)
            Field("ইমেইল", email, { email = it }, keyboard = KeyboardType.Email)
            Field("পাসওয়ার্ড", password, { password = it }, keyboard = KeyboardType.Password, password = true)
            TextButton(onClick = {
                if (email.isBlank()) { error = "আগে ইমেইল লিখুন"; return@TextButton }
                scope.launch {
                    info = runCatching { Api.forgotPassword(email) }.getOrElse { it.message }
                    error = null
                }
            }, modifier = Modifier.align(Alignment.End)) { Text("পাসওয়ার্ড ভুলে গেছেন?", color = Maroon, fontWeight = FontWeight.SemiBold) }
            error?.let { Text(it, color = RedInk, style = MaterialTheme.typography.bodyMedium) }
            info?.let { Notice(it) }
            PrimaryButton("লগইন", loading = loading, onClick = {
                if (email.isBlank() || password.isBlank()) { error = "ইমেইল ও পাসওয়ার্ড দিন"; return@PrimaryButton }
                loading = true; error = null
                scope.launch {
                    runCatching { Api.login(email, password) }
                        .onSuccess { (t, u) -> AppState.saveSession(t, u); onDone() }
                        .onFailure { error = it.message }
                    loading = false
                }
            })
            Row(verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.weight(1f).height(1.dp).background(Line))
                Text("  অথবা  ", color = Muted, style = MaterialTheme.typography.bodySmall)
                Box(Modifier.weight(1f).height(1.dp).background(Line))
            }
            SecondaryButton("নতুন অ্যাকাউন্ট খুলুন", onRegister, Modifier.fillMaxWidth().height(52.dp))
            TextButton(onClick = onSkip, modifier = Modifier.align(Alignment.CenterHorizontally)) {
                Text("লগইন ছাড়া পণ্য দেখুন", color = Muted)
            }
        }
    }
}

@Composable
fun RegisterScreen(onBack: () -> Unit, onDone: () -> Unit) {
    var shop by remember { mutableStateOf("") }
    var name by remember { mutableStateOf("") }
    var email by remember { mutableStateOf("") }
    var phone by remember { mutableStateOf("") }
    var city by remember { mutableStateOf("") }
    var address by remember { mutableStateOf("") }
    var pass by remember { mutableStateOf("") }
    var pass2 by remember { mutableStateOf("") }
    var ref by remember { mutableStateOf("") }
    var agree by remember { mutableStateOf(true) }
    var loading by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()

    Scaffold(topBar = { MaroonTopBar("নতুন অ্যাকাউন্ট", onBack) }, containerColor = Ground) { pad ->
        Column(
            Modifier.padding(pad).consumeWindowInsets(pad).imePadding().fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 20.dp, vertical = 16.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            Text("দোকান বা ব্যবসার তথ্য দিন। যাচাই হওয়ার পর পাইকারি দাম দেখতে পাবেন।", color = Muted, style = MaterialTheme.typography.bodyMedium)
            Field("দোকান / ব্যবসার নাম", shop, { shop = it })
            Field("আপনার নাম *", name, { name = it })
            Field("মোবাইল নম্বর *", phone, { phone = it }, placeholder = "01XXXXXXXXX", keyboard = KeyboardType.Phone)
            Field("ইমেইল *", email, { email = it }, keyboard = KeyboardType.Email)
            Field("জেলা / শহর", city, { city = it })
            Field("ঠিকানা", address, { address = it }, singleLine = false)
            Field("পাসওয়ার্ড * (কমপক্ষে ৮ অক্ষর)", pass, { pass = it }, keyboard = KeyboardType.Password, password = true)
            Field("পাসওয়ার্ড আবার লিখুন *", pass2, { pass2 = it }, keyboard = KeyboardType.Password, password = true)
            Column(
                Modifier.fillMaxWidth().background(AmberBg, RoundedCornerShape(14.dp))
                    .border(1.5.dp, Color(0xFFE2C49A), RoundedCornerShape(14.dp)).padding(12.dp),
                verticalArrangement = Arrangement.spacedBy(6.dp),
            ) {
                Text("রেফারেন্স মোবাইল নম্বর (ঐচ্ছিক)", color = AmberInk, fontWeight = FontWeight.Bold)
                Field("রেফারেন্স নম্বর", ref, { ref = it }, placeholder = "যিনি আপনাকে পরিচয় করিয়েছেন", keyboard = KeyboardType.Phone)
                Text("থাকলে দিন, না থাকলে খালি রাখুন।", color = AmberInk, style = MaterialTheme.typography.bodySmall)
            }
            Row(verticalAlignment = Alignment.CenterVertically) {
                Checkbox(agree, { agree = it }, colors = CheckboxDefaults.colors(checkedColor = Maroon))
                Text("শর্তাবলী মেনে নিচ্ছি")
            }
            error?.let { Text(it, color = RedInk) }
            PrimaryButton("অ্যাকাউন্ট খুলুন", loading = loading, enabled = agree, onClick = {
                if (pass != pass2) { error = "দুই পাসওয়ার্ড মিলছে না"; return@PrimaryButton }
                loading = true; error = null
                scope.launch {
                    runCatching {
                        Api.register(
                            mapOf(
                                "name" to name.trim(), "business_name" to shop.trim(), "email" to email.trim().lowercase(),
                                "phone" to phone.filter { it.isDigit() || it == '+' }, "city" to city.trim(), "address" to address.trim(),
                                "password" to pass, "password_confirmation" to pass2,
                                "reference_phone" to ref.filter { it.isDigit() || it == '+' },
                            ),
                        )
                    }.onSuccess { (t, u) -> AppState.saveSession(t, u); onDone() }
                        .onFailure { error = it.message }
                    loading = false
                }
            })
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.Center, verticalAlignment = Alignment.CenterVertically) {
                Text("আগে থেকেই অ্যাকাউন্ট আছে?")
                TextButton(onClick = onBack) { Text("লগইন", color = Maroon, fontWeight = FontWeight.Bold) }
            }
        }
    }
}
