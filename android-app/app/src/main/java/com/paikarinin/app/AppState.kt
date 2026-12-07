package com.paikarinin.app

import android.content.Context
import android.content.SharedPreferences
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import kotlinx.serialization.Serializable
import kotlinx.serialization.builtins.ListSerializer
import java.text.DecimalFormat
import java.text.DecimalFormatSymbols
import java.util.Locale

@Serializable
data class CartLine(
    val productId: Long,
    val slug: String,
    val name: String,
    val image: String? = null,
    val unit: String? = null,
    val qty: Int,
    val moq: Int = 1,
    val step: Int = 1,
    val tiers: List<Tier> = emptyList(),
    val variantId: Long? = null,
    val variantName: String? = null,
) {
    val key: String get() = "$productId-${variantId ?: 0}"

    fun unitPrice(): Double? = tiers.sortedBy { it.min_qty }.lastOrNull { it.min_qty <= qty }?.unit_price
        ?: tiers.minByOrNull { it.min_qty }?.unit_price

    fun lineTotal(): Double = (unitPrice() ?: 0.0) * qty
}

object AppState {
    private lateinit var prefs: SharedPreferences

    var user by mutableStateOf<User?>(null)
    var loggedIn by mutableStateOf(false)
    val cart = mutableStateListOf<CartLine>()

    fun init(ctx: Context) {
        prefs = ctx.getSharedPreferences("paikarinin", Context.MODE_PRIVATE)
        Api.token = prefs.getString("token", null)
        loggedIn = Api.token != null
        user = prefs.getString("user", null)?.let { runCatching { Api.json.decodeFromString(User.serializer(), it) }.getOrNull() }
        prefs.getString("cart", null)?.let {
            runCatching { Api.json.decodeFromString(ListSerializer(CartLine.serializer()), it) }.getOrNull()?.let { l -> cart.addAll(l) }
        }
        Api.onUnauthorized = { clearSession() }
    }

    fun saveSession(token: String, u: User) {
        Api.token = token
        prefs.edit().putString("token", token).apply()
        updateUser(u)
        loggedIn = true
    }

    fun updateUser(u: User) {
        user = u
        prefs.edit().putString("user", Api.json.encodeToString(User.serializer(), u)).apply()
    }

    fun clearSession() {
        Api.token = null
        prefs.edit().remove("token").remove("user").apply()
        user = null
        loggedIn = false
    }

    fun addToCart(p: Product, qty: Int, variant: Variant? = null) {
        val pr = variant?.pricing ?: p.pricing
        val line = CartLine(p.id, p.slug, p.name, p.image, p.unit, qty, pr.moq, pr.order_step, pr.tiers, variant?.id, variant?.name)
        val i = cart.indexOfFirst { it.key == line.key }
        if (i >= 0) cart[i] = line else cart.add(line)
        saveCart()
    }

    fun setQty(key: String, qty: Int) {
        val i = cart.indexOfFirst { it.key == key }
        if (i >= 0) { cart[i] = cart[i].copy(qty = qty); saveCart() }
    }

    fun remove(key: String) { cart.removeAll { it.key == key }; saveCart() }
    fun clearCart() { cart.clear(); saveCart() }

    private fun saveCart() {
        prefs.edit().putString("cart", Api.json.encodeToString(ListSerializer(CartLine.serializer()), cart.toList())).apply()
    }
}

private val bnDigits = "০১২৩৪৫৬৭৮৯"
fun String.bn(): String = map { if (it in '0'..'9') bnDigits[it - '0'] else it }.joinToString("")
fun Int.bn(): String = toString().bn()

fun money(v: Double?): String {
    if (v == null) return "—"
    val f = DecimalFormat("#,##,##0.##", DecimalFormatSymbols(Locale.US))
    return "৳" + f.format(v).bn()
}

/** 01XXXXXXXXX form of a Bangladeshi mobile number, like the website's Phone::local. */
fun localPhone(p: String?): String? {
    var d = p.orEmpty().filter { it.isDigit() }
    if (d.startsWith("880")) d = d.substring(2)
    return if (Regex("^01[3-9]\\d{8}$").matches(d)) d else null
}

fun referralLink(phone: String?): String = BuildConfig.SITE_URL + "/register?ref=" + (localPhone(phone) ?: phone.orEmpty())

fun shortDate(iso: String?): String {
    if (iso.isNullOrBlank() || iso.length < 10) return ""
    val months = listOf("জানুয়ারি", "ফেব্রুয়ারি", "মার্চ", "এপ্রিল", "মে", "জুন", "জুলাই", "আগস্ট", "সেপ্টেম্বর", "অক্টোবর", "নভেম্বর", "ডিসেম্বর")
    val m = iso.substring(5, 7).toIntOrNull() ?: return iso
    val d = iso.substring(8, 10).toIntOrNull() ?: return iso
    return "${d.bn()} ${months[m - 1]} ${iso.substring(0, 4).bn()}"
}
