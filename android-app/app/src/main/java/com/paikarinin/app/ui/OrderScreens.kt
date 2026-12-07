package com.paikarinin.app.ui

import android.content.Intent
import android.net.Uri
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.paikarinin.app.Api
import com.paikarinin.app.Order
import com.paikarinin.app.bn
import com.paikarinin.app.money
import com.paikarinin.app.shortDate

private val tabs = listOf(
    "সব" to emptySet(),
    "চলমান" to setOf("pending", "confirmed", "processing", "shipped"),
    "ডেলিভারড" to setOf("delivered"),
    "রিটার্ন" to setOf("returned"),
    "বাতিল" to setOf("cancelled"),
)

@Composable
fun OrdersScreen(openOrder: (String) -> Unit) {
    var orders by remember { mutableStateOf<List<Order>?>(null) }
    var error by remember { mutableStateOf<String?>(null) }
    var reload by remember { mutableIntStateOf(0) }
    var tab by remember { mutableIntStateOf(0) }
    LaunchedEffect(reload) { error = null; runCatching { Api.orders() }.onSuccess { orders = it }.onFailure { error = it.message } }

    Scaffold(topBar = { MaroonTopBar("আমার অর্ডার") }, containerColor = Ground) { pad ->
        Column(Modifier.padding(pad)) {
            LazyRow(Modifier.background(Color.White).fillMaxWidth(), contentPadding = PaddingValues(horizontal = 6.dp)) {
                items(tabs.size) { i ->
                    val on = i == tab
                    Column(Modifier.clickable { tab = i }.padding(horizontal = 14.dp, vertical = 10.dp), horizontalAlignment = Alignment.CenterHorizontally) {
                        Text(tabs[i].first, color = if (on) Maroon else Color(0xFF4A3838), fontWeight = if (on) FontWeight.Bold else FontWeight.Normal)
                        Box(Modifier.padding(top = 6.dp).height(3.dp).size(width = 40.dp, height = 3.dp).background(if (on) Maroon else Color.Transparent))
                    }
                }
            }
            when {
                error != null -> ErrorBox(error!!) { reload++ }
                orders == null -> Loading()
                else -> {
                    val f = tabs[tab].second
                    val list = orders!!.filter { f.isEmpty() || it.status in f }
                    if (list.isEmpty()) Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) { Text("কোনো অর্ডার নেই", color = Muted) }
                    else LazyColumn(contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        items(list, key = { it.order_number }) { o -> OrderCard(o) { openOrder(o.order_number) } }
                    }
                }
            }
        }
    }
}

@Composable
private fun OrderCard(o: Order, onClick: () -> Unit) {
    Box(Modifier.clickable(onClick = onClick)) {
        Card(border = if (o.status == "shipped") Maroon else Line) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text("অর্ডার #${o.order_number}", style = MaterialTheme.typography.titleSmall, modifier = Modifier.weight(1f))
                val (bg, ink) = statusColors(o.status)
                Pill(o.status_label, bg, ink)
            }
            Text(shortDate(o.created_at), color = Muted, style = MaterialTheme.typography.bodySmall)
            if (o.status in setOf("pending", "confirmed", "processing", "shipped", "delivered")) Progress(o.status)
            Row {
                Text(money(o.total), color = Maroon, fontWeight = FontWeight.Bold, modifier = Modifier.weight(1f))
                if (o.due_amount > 0) Text("বাকি ${money(o.due_amount)}", color = Muted, style = MaterialTheme.typography.bodySmall)
            }
        }
    }
}

@Composable
private fun Progress(status: String) {
    val steps = listOf("অপেক্ষমাণ", "কনফার্মড", "পাঠানো", "ডেলিভারড")
    val idx = when (status) { "pending" -> 0; "confirmed", "processing" -> 1; "shipped" -> 2; else -> 3 }
    Column {
        Row(verticalAlignment = Alignment.CenterVertically) {
            steps.indices.forEach { i ->
                Box(Modifier.size(12.dp).background(if (i <= idx) Maroon else Line, CircleShape))
                if (i < steps.lastIndex) Box(Modifier.weight(1f).height(3.dp).background(if (i < idx) Maroon else Line))
            }
        }
        Row(horizontalArrangement = Arrangement.SpaceBetween, modifier = Modifier.fillMaxWidth()) {
            steps.forEach { Text(it, color = Muted, style = MaterialTheme.typography.labelSmall) }
        }
    }
}

@Composable
fun OrderDetailScreen(number: String, onBack: () -> Unit) {
    var order by remember { mutableStateOf<Order?>(null) }
    var error by remember { mutableStateOf<String?>(null) }
    var reload by remember { mutableIntStateOf(0) }
    val ctx = LocalContext.current
    LaunchedEffect(number, reload) { error = null; runCatching { Api.order(number) }.onSuccess { order = it }.onFailure { error = it.message } }

    Scaffold(topBar = { MaroonTopBar("অর্ডার #$number", onBack) }, containerColor = Ground) { pad ->
        val o = order
        when {
            error != null -> Box(Modifier.padding(pad)) { ErrorBox(error!!) { reload++ } }
            o == null -> Box(Modifier.padding(pad)) { Loading() }
            else -> Column(Modifier.padding(pad).verticalScroll(rememberScrollState()).padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                Card {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Text(shortDate(o.created_at), color = Muted, modifier = Modifier.weight(1f))
                        val (bg, ink) = statusColors(o.status); Pill(o.status_label, bg, ink)
                    }
                    if (o.status in setOf("pending", "confirmed", "processing", "shipped", "delivered")) Progress(o.status)
                    o.courier?.let { c ->
                        Text("কুরিয়ার: ${c.name ?: ""} ${c.tracking_code?.let { "· $it" } ?: ""}", style = MaterialTheme.typography.bodySmall)
                        c.tracking_url?.let { url -> SecondaryButton("কুরিয়ার ট্র্যাকিং", { ctx.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(url))) }) }
                    }
                }
                Card {
                    Text("পণ্য", style = MaterialTheme.typography.titleSmall)
                    o.items.orEmpty().forEach { i ->
                        Row {
                            Column(Modifier.weight(1f)) {
                                Text(i.name + (i.variant_name?.let { " ($it)" } ?: ""), style = MaterialTheme.typography.bodyMedium)
                                Text("${money(i.unit_price)} × ${i.quantity.bn()} ${i.unit ?: ""}", color = Muted, style = MaterialTheme.typography.bodySmall)
                            }
                            Text(money(i.line_total), fontWeight = FontWeight.SemiBold)
                        }
                    }
                }
                Card {
                    Line2("সাবটোটাল", money(o.subtotal))
                    if (o.discount > 0) Line2("ডিসকাউন্ট", "− " + money(o.discount))
                    Line2("ডেলিভারি চার্জ", money(o.shipping_charge))
                    Row { Text("মোট", style = MaterialTheme.typography.titleMedium, modifier = Modifier.weight(1f)); Text(money(o.total), color = Maroon, style = MaterialTheme.typography.titleMedium) }
                    if (o.due_amount > 0) Line2("বাকি", money(o.due_amount))
                }
                o.shipping?.let { s ->
                    Card {
                        Text("ডেলিভারি ঠিকানা", style = MaterialTheme.typography.titleSmall)
                        Text(listOfNotNull(s.name, s.phone).joinToString(" · "))
                        Text(listOfNotNull(s.address, s.city).joinToString(", "), color = Muted, style = MaterialTheme.typography.bodySmall)
                    }
                }
            }
        }
    }
}

@Composable
private fun Line2(a: String, b: String) = Row { Text(a, modifier = Modifier.weight(1f)); Text(b) }
