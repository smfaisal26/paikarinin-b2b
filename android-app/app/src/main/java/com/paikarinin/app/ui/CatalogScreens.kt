package com.paikarinin.app.ui

import android.content.ClipData
import android.content.ClipboardManager
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.widget.Toast
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.grid.GridCells
import androidx.compose.foundation.lazy.grid.GridItemSpan
import androidx.compose.foundation.lazy.grid.LazyVerticalGrid
import androidx.compose.foundation.lazy.grid.items
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Add
import androidx.compose.material.icons.filled.ContentCopy
import androidx.compose.material.icons.filled.Lock
import androidx.compose.material.icons.filled.Remove
import androidx.compose.material.icons.filled.Search
import androidx.compose.material.icons.filled.Share
import androidx.compose.material3.FilterChip
import androidx.compose.material3.FilterChipDefaults
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateListOf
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
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import coil.compose.AsyncImage
import com.paikarinin.app.Api
import com.paikarinin.app.AppState
import com.paikarinin.app.Category
import com.paikarinin.app.Product
import com.paikarinin.app.Variant
import com.paikarinin.app.R
import com.paikarinin.app.bn
import com.paikarinin.app.money
import kotlinx.coroutines.launch

@Composable
fun PriceBanner() {
    val u = AppState.user
    val scope = rememberCoroutineScope()
    val ctx = LocalContext.current
    when {
        !AppState.loggedIn -> Notice("লগইন বা রেজিস্ট্রেশন করলে পাইকারি দাম দেখতে পাবেন।", "দাম দেখতে লগইন করুন")
        u == null || u.can_view_prices -> Unit
        !u.email_verified -> Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
            Notice("আপনার ইমেইলে পাঠানো লিংকে ক্লিক করে ভেরিফাই করুন। তারপর অ্যাকাউন্ট যাচাই হবে।", "ইমেইল ভেরিফাই বাকি")
            TextButton(onClick = {
                scope.launch {
                    val m = runCatching { Api.resendVerification() }.getOrElse { it.message ?: "" }
                    Toast.makeText(ctx, m, Toast.LENGTH_LONG).show()
                }
            }) { Text("ভেরিফিকেশন লিংক আবার পাঠান", color = Maroon, fontWeight = FontWeight.SemiBold) }
        }
        else -> Notice("যাচাই শেষ হলে সব পাইকারি দাম দেখতে ও অর্ডার করতে পারবেন।", "অ্যাকাউন্ট যাচাই চলছে")
    }
}

@Composable
fun ProductCard(p: Product, onClick: () -> Unit) {
    Column(
        Modifier.fillMaxWidth().clip(RoundedCornerShape(14.dp)).background(Color.White)
            .border(1.dp, Line, RoundedCornerShape(14.dp)).clickable(onClick = onClick),
    ) {
        AsyncImage(
            model = p.image, contentDescription = p.name, contentScale = ContentScale.Crop,
            modifier = Modifier.fillMaxWidth().aspectRatio(1f).background(MaroonSoft),
        )
        Column(Modifier.padding(start = 10.dp, end = 10.dp, top = 8.dp, bottom = 10.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            Text(p.name, style = MaterialTheme.typography.titleSmall, maxLines = 2, overflow = TextOverflow.Ellipsis)
            Text("সর্বনিম্ন ${p.pricing.moq.bn()} ${p.unit ?: "পিস"}", color = Muted, style = MaterialTheme.typography.labelSmall)
            if (p.pricing.price_visible) {
                Text(money(p.pricing.unit_price) + " / ${p.unit ?: "পিস"}", color = Maroon, fontWeight = FontWeight.Bold)
            } else {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Icon(Icons.Filled.Lock, null, tint = Maroon, modifier = Modifier.size(14.dp))
                    Text(" দাম লুকানো", color = Maroon, fontWeight = FontWeight.Bold, style = MaterialTheme.typography.bodySmall)
                }
            }
            if (!p.canOrder) Text("স্টক আউট", color = RedInk, style = MaterialTheme.typography.labelSmall)
        }
    }
}

@Composable
fun SearchBox(value: String, onChange: (String) -> Unit, onSearch: () -> Unit) {
    OutlinedTextField(
        value = value, onValueChange = onChange,
        placeholder = { Text("প্রোডাক্ট খুঁজুন…") },
        leadingIcon = { Icon(Icons.Filled.Search, null) },
        singleLine = true,
        keyboardOptions = KeyboardOptions(imeAction = ImeAction.Search),
        keyboardActions = KeyboardActions(onSearch = { onSearch() }),
        shape = RoundedCornerShape(12.dp),
        colors = OutlinedTextFieldDefaults.colors(
            unfocusedContainerColor = Color(0xFFF6F0F0), focusedContainerColor = Color.White, unfocusedBorderColor = Color.Transparent,
        ),
        modifier = Modifier.fillMaxWidth(),
    )
}

/** Home and filtered product list share this screen. */
@Composable
fun HomeScreen(openProduct: (String) -> Unit, initialCategory: String? = null, title: String? = null, onBack: (() -> Unit)? = null) {
    var categories by remember { mutableStateOf<List<Category>>(emptyList()) }
    var selected by remember { mutableStateOf(initialCategory) }
    var query by remember { mutableStateOf("") }
    var applied by remember { mutableStateOf("") }
    val products = remember { mutableStateListOf<Product>() }
    var page by remember { mutableIntStateOf(1) }
    var lastPage by remember { mutableIntStateOf(1) }
    var loading by remember { mutableStateOf(true) }
    var error by remember { mutableStateOf<String?>(null) }
    var reload by remember { mutableIntStateOf(0) }
    val scope = rememberCoroutineScope()

    LaunchedEffect(Unit) { runCatching { Api.categories() }.onSuccess { categories = it } }
    LaunchedEffect(selected, applied, reload, AppState.loggedIn) {
        loading = true; error = null
        runCatching { Api.products(1, applied, selected) }
            .onSuccess { products.clear(); products.addAll(it.items); page = 1; lastPage = it.lastPage }
            .onFailure { error = it.message }
        loading = false
    }

    Scaffold(
        containerColor = Ground,
        topBar = {
            if (title != null) MaroonTopBar(title, onBack)
            else Column(Modifier.background(Maroon).statusBarsPadding()) {
                Column(Modifier.background(Color.White).padding(horizontal = 14.dp, vertical = 10.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    Image(painterResource(R.drawable.logo), contentDescription = "পাইকারী নিন", modifier = Modifier.height(36.dp))
                    SearchBox(query, { query = it }) { applied = query.trim() }
                }
            }
        },
    ) { pad ->
        LazyVerticalGrid(
            columns = GridCells.Fixed(2),
            modifier = Modifier.padding(pad).fillMaxSize(),
            contentPadding = PaddingValues(14.dp),
            horizontalArrangement = Arrangement.spacedBy(10.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            item(span = { GridItemSpan(2) }) { PriceBanner() }
            if (title == null && categories.isNotEmpty()) item(span = { GridItemSpan(2) }) {
                LazyRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    item { CatChip("সব", selected == null) { selected = null } }
                    items(categories) { c -> CatChip(c.name, selected == c.slug) { selected = c.slug } }
                }
            }
            item(span = { GridItemSpan(2) }) {
                Text(if (applied.isNotBlank()) "\"$applied\" খোঁজার ফল" else "পাইকারি পণ্য", style = MaterialTheme.typography.titleMedium)
            }
            when {
                loading && products.isEmpty() -> item(span = { GridItemSpan(2) }) { Box(Modifier.height(200.dp)) { Loading() } }
                error != null && products.isEmpty() -> item(span = { GridItemSpan(2) }) { Box(Modifier.height(240.dp)) { ErrorBox(error!!) { reload++ } } }
                products.isEmpty() -> item(span = { GridItemSpan(2) }) { Text("কোনো পণ্য পাওয়া যায়নি", color = Muted) }
                else -> {
                    items(products, key = { it.id }) { p -> ProductCard(p) { openProduct(p.slug) } }
                    if (page < lastPage) item(span = { GridItemSpan(2) }) {
                        SecondaryButton("আরও দেখুন", {
                            scope.launch {
                                runCatching { Api.products(page + 1, applied, selected) }.onSuccess {
                                    products.addAll(it.items.filter { n -> products.none { o -> o.id == n.id } })
                                    page = it.currentPage; lastPage = it.lastPage
                                }
                            }
                        }, Modifier.fillMaxWidth())
                    }
                }
            }
        }
    }
}

@Composable
private fun CatChip(label: String, on: Boolean, onClick: () -> Unit) {
    FilterChip(
        selected = on, onClick = onClick, label = { Text(label) },
        shape = RoundedCornerShape(18.dp),
        colors = FilterChipDefaults.filterChipColors(
            selectedContainerColor = Maroon, selectedLabelColor = Color.White, containerColor = Color.White,
        ),
    )
}

@Composable
fun CategoriesScreen(openCategory: (Category) -> Unit) {
    var cats by remember { mutableStateOf<List<Category>?>(null) }
    var error by remember { mutableStateOf<String?>(null) }
    var reload by remember { mutableIntStateOf(0) }
    LaunchedEffect(reload) { error = null; runCatching { Api.categories() }.onSuccess { cats = it }.onFailure { error = it.message } }
    Scaffold(topBar = { MaroonTopBar("ক্যাটাগরি") }, containerColor = Ground) { pad ->
        Box(Modifier.padding(pad)) {
            when {
                error != null -> ErrorBox(error!!) { reload++ }
                cats == null -> Loading()
                else -> LazyVerticalGrid(
                    GridCells.Fixed(2), contentPadding = PaddingValues(14.dp),
                    horizontalArrangement = Arrangement.spacedBy(10.dp), verticalArrangement = Arrangement.spacedBy(10.dp),
                ) {
                    items(cats!!) { c ->
                        Column(
                            Modifier.clip(RoundedCornerShape(14.dp)).background(Color.White).border(1.dp, Line, RoundedCornerShape(14.dp))
                                .clickable { openCategory(c) }.padding(10.dp),
                            horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(6.dp),
                        ) {
                            AsyncImage(c.image, null, contentScale = ContentScale.Crop, modifier = Modifier.size(84.dp).clip(RoundedCornerShape(12.dp)).background(MaroonSoft))
                            Text(c.name, style = MaterialTheme.typography.titleSmall, maxLines = 2)
                            c.products_count?.let { Text("${it.bn()}টি পণ্য", color = Muted, style = MaterialTheme.typography.labelSmall) }
                        }
                    }
                }
            }
        }
    }
}

@Composable
fun ProductScreen(slug: String, onBack: () -> Unit, openCart: () -> Unit, needLogin: () -> Unit) {
    var product by remember { mutableStateOf<Product?>(null) }
    var error by remember { mutableStateOf<String?>(null) }
    var reload by remember { mutableIntStateOf(0) }
    var qty by remember { mutableIntStateOf(1) }
    var qtyText by remember { mutableStateOf("1") }
    var variant by remember { mutableStateOf<Variant?>(null) }
    val ctx = LocalContext.current

    LaunchedEffect(slug, reload) {
        error = null
        runCatching { Api.product(slug) }.onSuccess {
            product = it
            variant = it.variants.firstOrNull { v -> v.canOrder } ?: it.variants.firstOrNull()
            qty = maxOf(1, (variant?.pricing ?: it.pricing).moq); qtyText = qty.toString()
        }.onFailure { error = it.message }
    }

    Scaffold(topBar = { MaroonTopBar("প্রোডাক্ট", onBack) }, containerColor = Ground, bottomBar = {
        val p = product
        if (p != null) {
        val pr = variant?.pricing ?: p.pricing
        val canOrder = variant?.canOrder ?: p.canOrder
        val unit = pr.tiers.sortedBy { it.min_qty }.lastOrNull { it.min_qty <= qty }?.unit_price ?: pr.unit_price
        Row(
            Modifier.fillMaxWidth().background(Color.White).border(1.dp, Line).navigationBarsPadding().padding(horizontal = 16.dp, vertical = 10.dp),
            verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            if (pr.price_visible) Column {
                Text("মোট (${qty.bn()} ${p.unit ?: "পিস"})", color = Muted, style = MaterialTheme.typography.labelSmall)
                Text(money((unit ?: 0.0) * qty), color = Maroon, style = MaterialTheme.typography.titleLarge)
            }
            PrimaryButton(if (pr.price_visible) "কার্টে যোগ করুন" else "দাম দেখতে লগইন / যাচাই", modifier = Modifier.weight(1f), enabled = canOrder, onClick = {
                if (!pr.price_visible) { if (!AppState.loggedIn) needLogin() else Toast.makeText(ctx, pr.price_message ?: "অ্যাকাউন্ট যাচাই বাকি", Toast.LENGTH_LONG).show(); return@PrimaryButton }
                val err = qtyError(qty, pr.moq, pr.order_step)
                if (err != null) { Toast.makeText(ctx, err, Toast.LENGTH_LONG).show(); return@PrimaryButton }
                AppState.addToCart(p, qty, variant)
                Toast.makeText(ctx, "কার্টে যোগ হয়েছে", Toast.LENGTH_SHORT).show()
                openCart()
            })
        }
        }
    }) { pad ->
        val p = product
        when {
            error != null -> Box(Modifier.padding(pad)) { ErrorBox(error!!) { reload++ } }
            p == null -> Box(Modifier.padding(pad)) { Loading() }
            else -> Column(Modifier.padding(pad).fillMaxSize().verticalScroll(rememberScrollState())) {
                val pr = variant?.pricing ?: p.pricing
                val inStock = variant?.in_stock ?: p.in_stock
                val canOrder = variant?.canOrder ?: p.canOrder
                val imgs = (p.images.ifEmpty { listOfNotNull(p.image) })
                if (imgs.isEmpty()) Box(Modifier.fillMaxWidth().height(240.dp).background(MaroonSoft))
                else LazyRow { items(imgs) { u -> AsyncImage(u, p.name, contentScale = ContentScale.Crop, modifier = Modifier.width(if (imgs.size > 1) 320.dp else 420.dp).height(260.dp).background(MaroonSoft)) } }
                Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    Text(p.name, style = MaterialTheme.typography.titleLarge)
                    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        if (inStock) Pill("স্টকে আছে", GreenBg, GreenInk) else if (canOrder) Pill("অর্ডার নেওয়া হচ্ছে", AmberBg, AmberInk) else Pill("স্টক আউট", RedBg, RedInk)
                        pr.customer_group?.let { Pill("আপনার গ্রুপ: $it", MaroonSoft, Maroon) }
                        Pill("সর্বনিম্ন অর্ডার ${pr.moq.bn()} ${p.unit ?: "পিস"}", Color(0xFFF1EDED), Color(0xFF4A3838))
                    }
                    if (p.variants.isNotEmpty()) {
                        Text("ভ্যারিয়েশন বেছে নিন", style = MaterialTheme.typography.titleSmall)
                        Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            p.variants.forEach { v ->
                                FilterChip(
                                    selected = variant?.id == v.id,
                                    onClick = {
                                        variant = v
                                        val m = (v.pricing ?: p.pricing).moq
                                        if (qty < m) { qty = m; qtyText = qty.toString() }
                                    },
                                    label = { Text(if (v.canOrder) v.name else "${v.name} (স্টক আউট)") },
                                    shape = RoundedCornerShape(18.dp),
                                    colors = FilterChipDefaults.filterChipColors(selectedContainerColor = Maroon, selectedLabelColor = Color.White, containerColor = Color.White),
                                )
                            }
                        }
                    }
                    if (pr.price_visible) {
                        Text("পরিমাণ অনুযায়ী দাম (প্রতি ${p.unit ?: "পিস"})", style = MaterialTheme.typography.titleSmall)
                        TierRow(pr, p.unit, qty)
                        pr.mrp?.let { Text("খুচরা মূল্য (MRP): ${money(it)}", color = Muted, style = MaterialTheme.typography.bodySmall) }
                        Card {
                            Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                                Text("পরিমাণ", style = MaterialTheme.typography.titleSmall, modifier = Modifier.weight(1f))
                                val step = maxOf(1, pr.order_step)
                                IconButton(onClick = { qty = maxOf(pr.moq, qty - step); qtyText = qty.toString() }) { Icon(Icons.Filled.Remove, "কমান", tint = Maroon) }
                                OutlinedTextField(
                                    value = qtyText, onValueChange = { t -> qtyText = t.filter { it.isDigit() }.take(7); qty = qtyText.toIntOrNull() ?: 0 },
                                    singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number),
                                    modifier = Modifier.width(90.dp), shape = RoundedCornerShape(12.dp),
                                )
                                IconButton(onClick = { qty += step; qtyText = qty.toString() }) { Icon(Icons.Filled.Add, "বাড়ান", tint = Maroon) }
                            }
                            qtyError(qty, pr.moq, pr.order_step)?.let { Text(it, color = RedInk, style = MaterialTheme.typography.bodySmall) }
                        }
                    } else {
                        Notice(pr.price_message ?: "দাম দেখতে লগইন করে অ্যাকাউন্ট যাচাই করুন।", "দাম লুকানো")
                    }
                    if (AppState.loggedIn) Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        SecondaryButton("ছবি ডাউনলোড", {
                            downloadImages(ctx, p.slug, p.images.ifEmpty { listOfNotNull(p.image) })
                        }, Modifier.weight(1f))
                        SecondaryButton("বিবরণ কপি", {
                            copy(ctx, listOfNotNull(p.name, p.short_description, p.description?.let { stripHtml(it) }).joinToString("\n\n"))
                        }, Modifier.weight(1f))
                    }
                    p.short_description?.let { Text(it, style = MaterialTheme.typography.bodyMedium) }
                    p.description?.let { Text(stripHtml(it), style = MaterialTheme.typography.bodyMedium, color = Color(0xFF4A3838)) }
                    Spacer(Modifier.height(12.dp))
                }
            }
        }
    }
}

@Composable
private fun TierRow(pricing: com.paikarinin.app.Pricing, unitName: String?, qty: Int) {
    val tiers = pricing.tiers.sortedBy { it.min_qty }
    val active = tiers.lastOrNull { it.min_qty <= qty }
    val base = tiers.firstOrNull()?.unit_price
    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        tiers.forEachIndexed { i, t ->
            val next = tiers.getOrNull(i + 1)?.min_qty
            val range = if (next != null) "${t.min_qty.bn()}–${(next - 1).bn()}" else "${t.min_qty.bn()}+"
            val on = t == active
            Column(
                Modifier.width(104.dp).background(if (on) MaroonSoft else Color.White, RoundedCornerShape(12.dp))
                    .border(if (on) 2.dp else 1.dp, if (on) Maroon else Line, RoundedCornerShape(12.dp)).padding(8.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
            ) {
                Text("$range ${unitName ?: "পিস"}", color = Muted, style = MaterialTheme.typography.labelSmall)
                Text(money(t.unit_price), color = Maroon, style = MaterialTheme.typography.titleMedium)
                if (base != null && base > 0 && t.unit_price < base) {
                    Text("${(((base - t.unit_price) / base) * 100).toInt().bn()}% সাশ্রয়", color = Muted, style = MaterialTheme.typography.labelSmall)
                }
            }
        }
    }
}

fun qtyError(qty: Int, moq: Int, step: Int): String? = when {
    qty < moq -> "সর্বনিম্ন ${moq.bn()} অর্ডার করতে হবে"
    step > 1 && qty % step != 0 -> "পরিমাণ ${step.bn()}-এর গুণিতক হতে হবে"
    else -> null
}

fun stripHtml(s: String): String = android.text.Html.fromHtml(s, android.text.Html.FROM_HTML_MODE_COMPACT).toString().trim()

fun copy(ctx: Context, text: String) {
    val cm = ctx.getSystemService(Context.CLIPBOARD_SERVICE) as ClipboardManager
    cm.setPrimaryClip(ClipData.newPlainText("Paikarinin", text))
    Toast.makeText(ctx, "কপি হয়েছে", Toast.LENGTH_SHORT).show()
}

fun share(ctx: Context, text: String) {
    val i = Intent(Intent.ACTION_SEND).apply { type = "text/plain"; putExtra(Intent.EXTRA_TEXT, text) }
    ctx.startActivity(Intent.createChooser(i, "শেয়ার করুন"))
}

fun downloadImages(ctx: Context, slug: String, urls: List<String>) {
    if (urls.isEmpty()) { Toast.makeText(ctx, "এই পণ্যের কোনো ছবি নেই", Toast.LENGTH_SHORT).show(); return }
    val dm = ctx.getSystemService(Context.DOWNLOAD_SERVICE) as android.app.DownloadManager
    urls.forEachIndexed { i, u ->
        val ext = u.substringAfterLast('.', "jpg").substringBefore('?').take(4)
        val req = android.app.DownloadManager.Request(Uri.parse(u))
            .setTitle("$slug-${i + 1}.$ext")
            .setNotificationVisibility(android.app.DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED)
            .setDestinationInExternalPublicDir(android.os.Environment.DIRECTORY_PICTURES, "Paikarinin/$slug-${i + 1}.$ext")
        dm.enqueue(req)
    }
    Toast.makeText(ctx, "${urls.size.bn()}টি ছবি ডাউনলোড হচ্ছে (Pictures/Paikarinin)", Toast.LENGTH_LONG).show()
}
