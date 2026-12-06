package com.paikarinin.app.ui

import android.content.Intent
import android.net.Uri
import android.widget.Toast
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.KeyboardArrowRight
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import coil.compose.AsyncImage
import com.paikarinin.app.Api
import com.paikarinin.app.AppState
import com.paikarinin.app.BuildConfig
import com.paikarinin.app.Claim
import com.paikarinin.app.Points
import com.paikarinin.app.Reward
import com.paikarinin.app.Wallet
import com.paikarinin.app.bn
import com.paikarinin.app.money
import com.paikarinin.app.referralLink
import com.paikarinin.app.shortDate
import kotlinx.coroutines.launch

private val HeroInk = Color(0xFFFFE1E1)

@Composable
fun AccountScreen(openPoints: () -> Unit, openWallet: () -> Unit, openOrders: () -> Unit, openLogin: () -> Unit) {
    val u = AppState.user
    val scope = rememberCoroutineScope()
    val ctx = LocalContext.current
    Scaffold(topBar = { MaroonTopBar("অ্যাকাউন্ট") }, containerColor = Ground) { pad ->
        Column(Modifier.padding(pad).fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            if (!AppState.loggedIn || u == null) {
                Notice("অর্ডার, পয়েন্ট ও রেফারেল দেখতে লগইন করুন।", "লগইন করা নেই")
                PrimaryButton("লগইন / রেজিস্ট্রেশন", openLogin)
            } else {
            Card {
                Text(u.business_name?.takeIf { it.isNotBlank() } ?: u.name, style = MaterialTheme.typography.titleLarge)
                Text(u.name, color = Muted)
                Text(listOfNotNull(u.phone, u.email).joinToString(" · "), color = Muted, style = MaterialTheme.typography.bodySmall)
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    u.customer_group?.let { Pill("গ্রুপ: $it", MaroonSoft, Maroon) }
                    if (u.can_view_prices) Pill("যাচাইকৃত", GreenBg, GreenInk) else Pill("যাচাই বাকি", AmberBg, AmberInk)
                }
            }
            PriceBanner()
            Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                Stat("পয়েন্ট", u.points_balance.bn(), Modifier.weight(1f), openPoints)
                Stat("ওয়ালেট", money(u.wallet_balance), Modifier.weight(1f), openWallet)
            }
            MenuRow("আমার অর্ডার", openOrders)
            MenuRow("পয়েন্ট ও গিফট", openPoints)
            MenuRow("রেফারেল ওয়ালেট", openWallet)
            MenuRow("ওয়েবসাইট খুলুন") { ctx.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(BuildConfig.SITE_URL))) }
            MenuRow("অ্যাকাউন্ট ডিলিট") { ctx.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(BuildConfig.SITE_URL + "/account/delete"))) }
            SecondaryButton("লগআউট", {
                scope.launch { Api.logout(); AppState.clearSession(); Toast.makeText(ctx, "লগআউট হয়েছে", Toast.LENGTH_SHORT).show() }
            }, Modifier.fillMaxWidth())
            }
            MenuRow("প্রাইভেসি পলিসি") { ctx.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(BuildConfig.SITE_URL + "/privacy"))) }
        }
    }
}

@Composable
private fun Stat(label: String, value: String, modifier: Modifier, onClick: () -> Unit) {
    Column(modifier.clip(RoundedCornerShape(14.dp)).background(Maroon).clickable(onClick = onClick).padding(14.dp)) {
        Text(label, color = HeroInk, style = MaterialTheme.typography.bodySmall)
        Text(value, color = Color.White, style = MaterialTheme.typography.titleLarge)
    }
}

@Composable
private fun MenuRow(label: String, onClick: () -> Unit) {
    Row(
        Modifier.fillMaxWidth().clip(RoundedCornerShape(14.dp)).background(Color.White).border(1.dp, Line, RoundedCornerShape(14.dp))
            .clickable(onClick = onClick).padding(horizontal = 14.dp, vertical = 14.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Text(label, style = MaterialTheme.typography.titleSmall, modifier = Modifier.weight(1f))
        Icon(Icons.AutoMirrored.Filled.KeyboardArrowRight, null, tint = Muted)
    }
}

@Composable
fun PointsScreen(onBack: () -> Unit, openWallet: () -> Unit) {
    var points by remember { mutableStateOf<Points?>(null) }
    var rewards by remember { mutableStateOf<List<Reward>>(emptyList()) }
    var claims by remember { mutableStateOf<List<Claim>>(emptyList()) }
    var error by remember { mutableStateOf<String?>(null) }
    var reload by remember { mutableIntStateOf(0) }
    var confirm by remember { mutableStateOf<Reward?>(null) }
    var claiming by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()
    val ctx = LocalContext.current

    LaunchedEffect(reload) {
        error = null
        runCatching { Api.points() }.onSuccess { points = it }.onFailure { error = it.message }
        runCatching { Api.rewards() }.onSuccess { rewards = it }
        runCatching { Api.claims() }.onSuccess { claims = it }
    }

    confirm?.let { r ->
        AlertDialog(
            onDismissRequest = { confirm = null },
            title = { Text("গিফট ক্লেইম করবেন?") },
            text = { Text("${r.title} — ${r.points_required.bn()} পয়েন্ট। অ্যাডমিন অনুমোদন করলে পয়েন্ট কাটা হবে।") },
            confirmButton = {
                TextButton(enabled = !claiming, onClick = {
                    claiming = true
                    scope.launch {
                        runCatching { Api.claim(r.id) }
                            .onSuccess { Toast.makeText(ctx, "ক্লেইম জমা হয়েছে, অনুমোদনের অপেক্ষায়", Toast.LENGTH_LONG).show(); reload++ }
                            .onFailure { Toast.makeText(ctx, it.message, Toast.LENGTH_LONG).show() }
                        claiming = false; confirm = null
                    }
                }) { Text("হ্যাঁ, ক্লেইম করুন", color = Maroon) }
            },
            dismissButton = { TextButton(onClick = { confirm = null }) { Text("না", color = Muted) } },
        )
    }

    Scaffold(topBar = { MaroonTopBar("পয়েন্ট ও গিফট", onBack) }, containerColor = Ground) { pad ->
        val p = points
        when {
            error != null && p == null -> Box(Modifier.padding(pad)) { ErrorBox(error!!) { reload++ } }
            p == null -> Box(Modifier.padding(pad)) { Loading() }
            else -> Column(Modifier.padding(pad).verticalScroll(rememberScrollState()).padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                Column(Modifier.fillMaxWidth().background(Maroon, RoundedCornerShape(18.dp)).padding(16.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                    Text("আপনার পয়েন্ট", color = HeroInk)
                    Text(p.balance.bn(), color = Color.White, style = MaterialTheme.typography.displaySmall)
                    if (p.reserved > 0) Text("ব্যবহারযোগ্য ${p.available.bn()} · ক্লেইমে আটকে ${p.reserved.bn()}", color = HeroInk, style = MaterialTheme.typography.bodySmall)
                    Box(Modifier.padding(top = 6.dp)) {
                        Text(
                            "রেফারেল ওয়ালেট", color = Maroon, fontWeight = FontWeight.Bold,
                            modifier = Modifier.clip(RoundedCornerShape(12.dp)).background(Color.White).clickable(onClick = openWallet).padding(horizontal = 16.dp, vertical = 10.dp),
                        )
                    }
                }
                claims.filter { it.status == "pending" }.forEach {
                    Notice("${it.reward_title ?: "গিফট"} (${it.points.bn()} পয়েন্ট) — অ্যাডমিন অনুমোদনের অপেক্ষায়", "ক্লেইম পেন্ডিং")
                }
                if (!p.enabled) Notice("পয়েন্ট সিস্টেম এখন বন্ধ আছে।")
                Text("গিফট বেছে নিন", style = MaterialTheme.typography.titleMedium)
                if (rewards.isEmpty()) Text("এখন কোনো গিফট নেই", color = Muted)
                rewards.chunked(2).forEach { row ->
                    Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                        row.forEach { r -> RewardCard(r, p.available, Modifier.weight(1f)) { confirm = r } }
                        if (row.size == 1) Box(Modifier.weight(1f))
                    }
                }
                if (claims.any { it.status != "pending" }) {
                    Text("আগের ক্লেইম", style = MaterialTheme.typography.titleMedium)
                    claims.filter { it.status != "pending" }.forEach { c ->
                        Card {
                            Row { Text(c.reward_title ?: "গিফট", modifier = Modifier.weight(1f), fontWeight = FontWeight.SemiBold); Text(c.status_label, color = Muted) }
                            c.admin_note?.let { Text(it, color = Muted, style = MaterialTheme.typography.bodySmall) }
                        }
                    }
                }
                if (p.history.isNotEmpty()) {
                    Text("পয়েন্টের ইতিহাস", style = MaterialTheme.typography.titleMedium)
                    Card {
                        p.history.forEach { h ->
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Column(Modifier.weight(1f)) {
                                    Text(h.type_label ?: "", fontWeight = FontWeight.SemiBold)
                                    Text(listOfNotNull(h.note, shortDate(h.created_at)).joinToString(" · "), color = Muted, style = MaterialTheme.typography.bodySmall)
                                }
                                Text((if (h.points > 0) "+" else "") + h.points.bn(), color = if (h.points >= 0) GreenInk else RedInk, fontWeight = FontWeight.Bold)
                            }
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun RewardCard(r: Reward, available: Int, modifier: Modifier, onClaim: () -> Unit) {
    Column(modifier.clip(RoundedCornerShape(14.dp)).background(Color.White).border(1.dp, Line, RoundedCornerShape(14.dp))) {
        AsyncImage(r.image, r.title, contentScale = ContentScale.Crop, modifier = Modifier.fillMaxWidth().height(90.dp).background(MaroonSoft))
        Column(Modifier.padding(10.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
            Text(r.title, style = MaterialTheme.typography.titleSmall)
            Text("${r.points_required.bn()} পয়েন্ট", color = Maroon, fontWeight = FontWeight.Bold)
            if (available >= r.points_required) {
                Text(
                    "ক্লেইম করুন", color = Color.White, fontWeight = FontWeight.Bold,
                    modifier = Modifier.fillMaxWidth().clip(RoundedCornerShape(10.dp)).background(Maroon).clickable(onClick = onClaim).padding(vertical = 10.dp),
                    textAlign = androidx.compose.ui.text.style.TextAlign.Center,
                )
            } else {
                Text(
                    "আরও ${(r.points_required - available).bn()} পয়েন্ট লাগবে", color = Color(0xFF5E4A4A), style = MaterialTheme.typography.labelSmall,
                    modifier = Modifier.fillMaxWidth().clip(RoundedCornerShape(10.dp)).background(Color(0xFFEFE7E7)).padding(vertical = 10.dp),
                    textAlign = androidx.compose.ui.text.style.TextAlign.Center,
                )
            }
        }
    }
}

@Composable
fun WalletScreen(onBack: () -> Unit) {
    var w by remember { mutableStateOf<Wallet?>(null) }
    var error by remember { mutableStateOf<String?>(null) }
    var reload by remember { mutableIntStateOf(0) }
    val ctx = LocalContext.current
    LaunchedEffect(reload) { error = null; runCatching { Api.wallet() }.onSuccess { w = it }.onFailure { error = it.message } }

    Scaffold(topBar = { MaroonTopBar("রেফারেল ওয়ালেট", onBack) }, containerColor = Ground) { pad ->
        val v = w
        when {
            error != null -> Box(Modifier.padding(pad)) { ErrorBox(error!!) { reload++ } }
            v == null -> Box(Modifier.padding(pad)) { Loading() }
            else -> Column(Modifier.padding(pad).verticalScroll(rememberScrollState()).padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                val rate = String.format(java.util.Locale.US, "%.2f", v.referral_percent).bn() + "%"
                Column(Modifier.fillMaxWidth().background(Maroon, RoundedCornerShape(18.dp)).padding(16.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                    Text("ওয়ালেট ব্যালেন্স", color = HeroInk)
                    Text(money(v.balance), color = Color.White, style = MaterialTheme.typography.displaySmall)
                    Row(Modifier.padding(top = 8.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        MiniStat("আপনার রেট", rate, Modifier.weight(1f))
                        MiniStat("আপনার রেফার", "${v.referrals_count.bn()}টি", Modifier.weight(1f))
                    }
                }
                if (v.referral_enabled) {
                    val link = referralLink(v.referral_code ?: AppState.user?.phone)
                    Card {
                        Text("দোকানদার বন্ধুদের আমন্ত্রণ জানান", style = MaterialTheme.typography.titleSmall)
                        Text("এই লিংক দিয়ে কেউ রেজিস্ট্রেশন করলে, তার প্রতিটি ডেলিভারড অর্ডারে আপনি $rate পাবেন।", color = Color(0xFF4A3838), style = MaterialTheme.typography.bodySmall)
                        Text(
                            link, color = Maroon, fontWeight = FontWeight.SemiBold,
                            modifier = Modifier.fillMaxWidth().clip(RoundedCornerShape(12.dp)).background(Color(0xFFFBF2F2))
                                .border(1.5.dp, Maroon, RoundedCornerShape(12.dp)).padding(horizontal = 12.dp, vertical = 10.dp),
                        )
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            SecondaryButton("লিংক কপি", { copy(ctx, link) }, Modifier.weight(1f))
                            PrimaryButton("শেয়ার করুন", {
                                share(ctx, "পাইকারী নিন-এ পাইকারি দামে পণ্য কিনুন। এই লিংক দিয়ে রেজিস্ট্রেশন করুন: $link")
                            }, Modifier.weight(1f))
                        }
                    }
                }
                Text("সাম্প্রতিক লেনদেন", style = MaterialTheme.typography.titleMedium)
                if (v.history.isEmpty()) Text("এখনো কোনো লেনদেন নেই", color = Muted)
                else Card {
                    v.history.forEach { t ->
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Column(Modifier.weight(1f)) {
                                Text(t.note?.takeIf { it.isNotBlank() } ?: (t.type_label ?: ""), fontWeight = FontWeight.SemiBold)
                                Text(listOfNotNull(t.type_label.takeIf { t.note != null }, shortDate(t.created_at)).joinToString(" · "), color = Muted, style = MaterialTheme.typography.bodySmall)
                            }
                            Text((if (t.amount > 0) "+" else "") + money(t.amount), color = if (t.amount >= 0) GreenInk else RedInk, fontWeight = FontWeight.Bold)
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun MiniStat(label: String, value: String, modifier: Modifier) {
    Column(modifier.background(Color(0x24FFFFFF), RoundedCornerShape(12.dp)).padding(horizontal = 10.dp, vertical = 8.dp)) {
        Text(label, color = HeroInk, style = MaterialTheme.typography.labelSmall)
        Text(value, color = Color.White, style = MaterialTheme.typography.titleMedium)
    }
}
