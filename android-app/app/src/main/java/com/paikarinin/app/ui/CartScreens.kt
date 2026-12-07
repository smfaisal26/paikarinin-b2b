package com.paikarinin.app.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Add
import androidx.compose.material.icons.filled.Delete
import androidx.compose.material.icons.filled.Remove
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.RadioButton
import androidx.compose.material3.RadioButtonDefaults
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import coil.compose.AsyncImage
import com.paikarinin.app.Api
import com.paikarinin.app.AppState
import com.paikarinin.app.CartLine
import com.paikarinin.app.OrderOptions
import com.paikarinin.app.bn
import com.paikarinin.app.money
import kotlinx.coroutines.launch

@Composable
fun CartScreen(onCheckout: () -> Unit, onShop: () -> Unit) {
    val cart = AppState.cart
    Scaffold(topBar = { MaroonTopBar("কার্ট") }, containerColor = Ground, bottomBar = {
        if (cart.isNotEmpty()) Column(Modifier.background(Color.White).border(1.dp, Line).navigationBarsPadding().padding(horizontal = 16.dp, vertical = 10.dp)) {
            Row(Modifier.fillMaxWidth().padding(bottom = 8.dp)) {
                Text("সাবটোটাল", modifier = Modifier.weight(1f))
                Text(money(cart.sumOf { it.lineTotal() }), color = Maroon, fontWeight = FontWeight.Bold)
            }
            PrimaryButton("চেকআউট করুন", onCheckout, enabled = cart.none { qtyError(it.qty, it.moq, it.step) != null })
        }
    }) { pad ->
        if (cart.isEmpty()) Column(Modifier.padding(pad).fillMaxSize().padding(24.dp), verticalArrangement = Arrangement.Center, horizontalAlignment = Alignment.CenterHorizontally) {
            Text("কার্ট খালি", style = MaterialTheme.typography.titleLarge)
            Text("পণ্য দেখে কার্টে যোগ করুন", color = Muted)
            Box(Modifier.padding(top = 12.dp)) { SecondaryButton("পণ্য দেখুন", onShop) }
        } else LazyColumn(Modifier.padding(pad), contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            items(cart, key = { it.key }) { CartRow(it) }
        }
    }
}

@Composable
private fun CartRow(l: CartLine) {
    Row(
        Modifier.fillMaxWidth().background(Color.White, RoundedCornerShape(14.dp)).border(1.dp, Line, RoundedCornerShape(14.dp)).padding(10.dp),
        horizontalArrangement = Arrangement.spacedBy(10.dp),
    ) {
        AsyncImage(l.image, null, contentScale = ContentScale.Crop, modifier = Modifier.size(64.dp).clip(RoundedCornerShape(10.dp)).background(MaroonSoft))
        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            Row(verticalAlignment = Alignment.Top) {
                Text(l.name, style = MaterialTheme.typography.titleSmall, maxLines = 2, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
                IconButton(onClick = { AppState.remove(l.key) }, modifier = Modifier.size(32.dp)) { Icon(Icons.Filled.Delete, "মুছুন", tint = Muted) }
            }
            l.variantName?.let { Text("ভ্যারিয়েশন: $it", color = Maroon, style = MaterialTheme.typography.bodySmall) }
            Text("${money(l.unitPrice())} × ${l.qty.bn()} ${l.unit ?: "পিস"}", color = Muted, style = MaterialTheme.typography.bodySmall)
            Row(verticalAlignment = Alignment.CenterVertically) {
                val step = maxOf(1, l.step)
                IconButton(onClick = { AppState.setQty(l.key, maxOf(l.moq, l.qty - step)) }) { Icon(Icons.Filled.Remove, "কমান", tint = Maroon) }
                Text(l.qty.bn(), fontWeight = FontWeight.Bold)
                IconButton(onClick = { AppState.setQty(l.key, l.qty + step) }) { Icon(Icons.Filled.Add, "বাড়ান", tint = Maroon) }
                Text(money(l.lineTotal()), color = Maroon, fontWeight = FontWeight.Bold, modifier = Modifier.weight(1f), textAlign = androidx.compose.ui.text.style.TextAlign.End)
            }
            qtyError(l.qty, l.moq, l.step)?.let { Text(it, color = RedInk, style = MaterialTheme.typography.bodySmall) }
        }
    }
}

@Composable
fun CheckoutScreen(onBack: () -> Unit, onPlaced: (String) -> Unit) {
    val u = AppState.user
    var name by remember { mutableStateOf(u?.business_name?.takeIf { it.isNotBlank() } ?: u?.name.orEmpty()) }
    var phone by remember { mutableStateOf(u?.phone.orEmpty()) }
    var address by remember { mutableStateOf(u?.address.orEmpty()) }
    var city by remember { mutableStateOf(u?.city.orEmpty()) }
    var area by remember { mutableStateOf("inside_dhaka") }
    var payment by remember { mutableStateOf("cod") }
    var note by remember { mutableStateOf("") }
    var options by remember { mutableStateOf<OrderOptions?>(null) }
    var error by remember { mutableStateOf<String?>(null) }
    var placing by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()
    val cart = AppState.cart

    LaunchedEffect(Unit) {
        runCatching { Api.orderOptions() }.onSuccess { o ->
            options = o
            if (o.payment_methods.none { it.value == payment }) o.payment_methods.firstOrNull()?.let { payment = it.value }
        }.onFailure { error = it.message }
    }
    val subtotal = cart.sumOf { it.lineTotal() }
    val ship = options?.shipping_charges?.let { if (area == "inside_dhaka") it.inside_dhaka else it.outside_dhaka } ?: 0.0
    val total = subtotal + ship

    Scaffold(topBar = { MaroonTopBar("চেকআউট", onBack) }, containerColor = Ground, bottomBar = {
        Box(Modifier.fillMaxWidth().background(Color.White).border(1.dp, Line).navigationBarsPadding().imePadding().padding(horizontal = 16.dp, vertical = 10.dp)) {
            PrimaryButton("অর্ডার কনফার্ম করুন · ${money(total)}", loading = placing, onClick = {
                if (name.isBlank() || phone.isBlank() || address.isBlank()) { error = "নাম, মোবাইল ও ঠিকানা দিন"; return@PrimaryButton }
                placing = true; error = null
                scope.launch {
                    runCatching {
                        Api.placeOrder(
                            cart.map { Triple(it.productId, it.variantId, it.qty) },
                            mapOf("name" to name.trim(), "phone" to phone.filter { it.isDigit() || it == '+' }, "address" to address.trim(), "city" to city.trim(), "area" to area),
                            payment, note,
                        )
                    }.onSuccess { AppState.clearCart(); onPlaced(it.order_number) }
                        .onFailure { error = it.message }
                    placing = false
                }
            })
        }
    }) { pad ->
        Column(
            Modifier.padding(pad).fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            Card {
                Text("ডেলিভারি ঠিকানা", style = MaterialTheme.typography.titleSmall)
                Field("নাম / দোকানের নাম", name, { name = it })
                Field("মোবাইল নম্বর", phone, { phone = it }, keyboard = KeyboardType.Phone)
                Field("ঠিকানা", address, { address = it }, singleLine = false)
                Field("জেলা / শহর", city, { city = it })
                Text("ডেলিভারি এলাকা", style = MaterialTheme.typography.labelLarge)
                Choice("ঢাকার ভিতরে · ${money(options?.shipping_charges?.inside_dhaka)}", area == "inside_dhaka") { area = "inside_dhaka" }
                Choice("ঢাকার বাইরে · ${money(options?.shipping_charges?.outside_dhaka)}", area == "outside_dhaka") { area = "outside_dhaka" }
            }
            Card {
                Text("পেমেন্ট", style = MaterialTheme.typography.titleSmall)
                val methods = options?.payment_methods ?: emptyList()
                if (methods.isEmpty()) Choice("ক্যাশ অন ডেলিভারি (COD)", true) {}
                methods.forEach { m -> Choice(m.label, payment == m.value) { payment = m.value } }
                if (payment == "cod") Text("পণ্য হাতে পেয়ে টাকা দিন।", color = Muted, style = MaterialTheme.typography.bodySmall)
            }
            Field("অর্ডার নিয়ে কিছু বলতে চাইলে (ঐচ্ছিক)", note, { note = it }, singleLine = false)
            Card {
                SumRow("সাবটোটাল (${cart.size.bn()}টি পণ্য)", money(subtotal))
                SumRow("ডেলিভারি চার্জ", money(ship))
                Box(Modifier.fillMaxWidth().height(1.dp).background(Line))
                Row { Text("মোট", style = MaterialTheme.typography.titleMedium, modifier = Modifier.weight(1f)); Text(money(total), color = Maroon, style = MaterialTheme.typography.titleMedium) }
                Text("চূড়ান্ত দাম ও ডিসকাউন্ট অর্ডারের সময় সার্ভার হিসাব করবে।", color = Muted, style = MaterialTheme.typography.labelSmall)
            }
            error?.let { Text(it, color = RedInk) }
        }
    }
}

@Composable
private fun SumRow(a: String, b: String) = Row { Text(a, modifier = Modifier.weight(1f)); Text(b) }

@Composable
fun Choice(label: String, on: Boolean, onClick: () -> Unit) {
    Row(
        Modifier.fillMaxWidth().clip(RoundedCornerShape(12.dp))
            .background(if (on) Color(0xFFFBF2F2) else Color.White)
            .border(if (on) 2.dp else 1.dp, if (on) Maroon else Line, RoundedCornerShape(12.dp))
            .clickable(onClick = onClick).padding(horizontal = 6.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        RadioButton(on, onClick, colors = RadioButtonDefaults.colors(selectedColor = Maroon))
        Text(label, fontWeight = if (on) FontWeight.SemiBold else FontWeight.Normal)
    }
}
