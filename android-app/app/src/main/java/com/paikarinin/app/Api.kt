package com.paikarinin.app

import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.contentOrNull
import kotlinx.serialization.json.decodeFromJsonElement
import kotlinx.serialization.json.jsonArray
import kotlinx.serialization.json.jsonObject
import kotlinx.serialization.json.jsonPrimitive
import okhttp3.HttpUrl.Companion.toHttpUrl
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody
import java.util.concurrent.TimeUnit

@Serializable
data class User(
    val id: Long = 0,
    val name: String = "",
    val email: String = "",
    val phone: String? = null,
    val business_name: String? = null,
    val address: String? = null,
    val city: String? = null,
    val points_balance: Int = 0,
    val wallet_balance: Double = 0.0,
    val customer_group: String? = null,
    val email_verified: Boolean = false,
    val can_view_prices: Boolean = false,
)

@Serializable
data class Category(val id: Long, val name: String, val slug: String, val image: String? = null, val products_count: Int? = null)

@Serializable
data class Tier(val min_qty: Int, val unit_price: Double)

@Serializable
data class Pricing(
    val price_visible: Boolean = false,
    val price_message: String? = null,
    val hidden_reason: String? = null,
    val currency: String? = null,
    val customer_group: String? = null,
    val quantity: Int? = null,
    val unit_price: Double? = null,
    val total: Double? = null,
    val mrp: Double? = null,
    val moq: Int = 1,
    val order_step: Int = 1,
    val tiers: List<Tier> = emptyList(),
    val quantity_errors: List<String> = emptyList(),
)

@Serializable
data class Variant(val id: Long, val name: String, val sku: String? = null, val in_stock: Boolean = true, val orderable: Boolean? = null, val pricing: Pricing? = null) {
    /** Can be ordered (server may allow ordering at stock 0); falls back to in_stock on older servers. */
    val canOrder: Boolean get() = orderable ?: in_stock
}

@Serializable
data class Product(
    val id: Long,
    val name: String,
    val slug: String,
    val sku: String? = null,
    val unit: String? = null,
    val short_description: String? = null,
    val description: String? = null,
    val image: String? = null,
    val images: List<String> = emptyList(),
    val in_stock: Boolean = true,
    val category: Category? = null,
    val pricing: Pricing = Pricing(),
    val variants: List<Variant> = emptyList(),
    val orderable: Boolean? = null,
) {
    val canOrder: Boolean get() = orderable ?: in_stock
}

@Serializable
data class Shipping(val name: String? = null, val phone: String? = null, val address: String? = null, val city: String? = null, val area: String? = null)

@Serializable
data class Courier(val name: String? = null, val status: String? = null, val tracking_code: String? = null, val tracking_url: String? = null)

@Serializable
data class OrderItem(val product_id: Long? = null, val variant_id: Long? = null, val variant_name: String? = null, val name: String = "", val unit: String? = null, val quantity: Int = 0, val unit_price: Double = 0.0, val line_total: Double = 0.0)

@Serializable
data class Order(
    val order_number: String,
    val status: String = "",
    val status_label: String = "",
    val payment_method: String = "",
    val subtotal: Double = 0.0,
    val discount: Double = 0.0,
    val shipping_charge: Double = 0.0,
    val total: Double = 0.0,
    val due_amount: Double = 0.0,
    val shipping: Shipping? = null,
    val courier: Courier? = null,
    val items: List<OrderItem>? = null,
    val created_at: String? = null,
)

@Serializable
data class PointTx(val id: Long, val points: Int, val type_label: String? = null, val note: String? = null, val created_at: String? = null)

@Serializable
data class Points(val enabled: Boolean = true, val balance: Int = 0, val available: Int = 0, val reserved: Int = 0, val history: List<PointTx> = emptyList())

@Serializable
data class WalletTx(val id: Long, val amount: Double, val type: String? = null, val type_label: String? = null, val note: String? = null, val created_at: String? = null)

@Serializable
data class Wallet(
    val balance: Double = 0.0,
    val referral_enabled: Boolean = true,
    val referral_percent: Double = 0.0,
    val referral_code: String? = null,
    val referrals_count: Int = 0,
    val history: List<WalletTx> = emptyList(),
)

@Serializable
data class Reward(val id: Long, val title: String, val description: String? = null, val image: String? = null, val points_required: Int = 0, val stock: Int? = null)

@Serializable
data class Claim(val id: Long, val reward_title: String? = null, val points: Int = 0, val status: String = "", val status_label: String = "", val admin_note: String? = null, val created_at: String? = null)

@Serializable
data class LabelValue(val value: String, val label: String)

@Serializable
data class ShippingCharges(val inside_dhaka: Double = 0.0, val outside_dhaka: Double = 0.0)

@Serializable
data class OrderOptions(val payment_methods: List<LabelValue> = emptyList(), val shipping_charges: ShippingCharges = ShippingCharges())

data class Page<T>(val items: List<T>, val currentPage: Int, val lastPage: Int)

class ApiException(message: String, val code: Int) : Exception(message)

object Api {
    val json = Json { ignoreUnknownKeys = true; coerceInputValues = true; explicitNulls = false; isLenient = true }
    private val client = OkHttpClient.Builder()
        .connectTimeout(20, TimeUnit.SECONDS)
        .readTimeout(30, TimeUnit.SECONDS)
        .build()
    private val JSON_TYPE = "application/json; charset=utf-8".toMediaType()

    var token: String? = null
    var onUnauthorized: () -> Unit = {}

    private suspend fun call(method: String, path: String, query: Map<String, String?> = emptyMap(), body: JsonObject? = null): JsonElement =
        withContext(Dispatchers.IO) {
            val url = (BuildConfig.API_BASE + path).toHttpUrl().newBuilder().apply {
                query.forEach { (k, v) -> if (!v.isNullOrBlank()) addQueryParameter(k, v) }
            }.build()
            val rb = Request.Builder().url(url).header("Accept", "application/json")
            token?.let { rb.header("Authorization", "Bearer $it") }
            when (method) {
                "GET" -> rb.get()
                else -> rb.method(method, (body ?: JsonObject(emptyMap())).toString().toRequestBody(JSON_TYPE))
            }
            val res = try {
                client.newCall(rb.build()).execute()
            } catch (e: Exception) {
                throw ApiException("ইন্টারনেট সংযোগ নেই বা সার্ভারে পৌঁছানো যাচ্ছে না।", 0)
            }
            res.use { r ->
                val text = r.body?.string().orEmpty()
                val el = runCatching { json.parseToJsonElement(text) }.getOrNull()
                if (!r.isSuccessful) {
                    if (r.code == 401) onUnauthorized()
                    throw ApiException(errorMessage(el, r.code), r.code)
                }
                el ?: JsonObject(emptyMap())
            }
        }

    private fun errorMessage(el: JsonElement?, code: Int): String {
        val obj = el as? JsonObject
        val first = (obj?.get("errors") as? JsonObject)?.values?.firstOrNull()
            ?.let { runCatching { it.jsonArray.first().jsonPrimitive.contentOrNull }.getOrNull() }
        return first ?: obj?.get("message")?.jsonPrimitive?.contentOrNull?.takeIf { it.isNotBlank() } ?: when (code) {
            401 -> "আবার লগইন করুন।"
            403 -> "ইমেইল ভেরিফাই করা হয়নি বা অনুমতি নেই।"
            404 -> "পাওয়া যায়নি।"
            429 -> "অনেকবার চেষ্টা হয়েছে, একটু পরে আবার চেষ্টা করুন।"
            else -> "সমস্যা হয়েছে ($code)। আবার চেষ্টা করুন।"
        }
    }

    private inline fun <reified T> JsonElement.data(): T = json.decodeFromJsonElement(jsonObject["data"]!!)
    private inline fun <reified T> JsonElement.field(name: String): T = json.decodeFromJsonElement(jsonObject[name]!!)

    private fun obj(vararg pairs: Pair<String, Any?>): JsonObject = JsonObject(pairs.mapNotNull { (k, v) ->
        when (v) {
            null -> null
            is JsonElement -> k to v
            is Number -> k to kotlinx.serialization.json.JsonPrimitive(v)
            is Boolean -> k to kotlinx.serialization.json.JsonPrimitive(v)
            else -> k to kotlinx.serialization.json.JsonPrimitive(v.toString())
        }
    }.toMap())

    // Auth
    suspend fun login(email: String, password: String): Pair<String, User> {
        val r = call("POST", "auth/login", body = obj("email" to email.trim().lowercase(), "password" to password, "device_name" to "android"))
        return r.jsonObject["token"]!!.jsonPrimitive.content to r.field<User>("user")
    }

    suspend fun register(fields: Map<String, String>): Pair<String, User> {
        val r = call("POST", "auth/register", body = obj(*(fields.filterValues { it.isNotBlank() }.toList() + ("device_name" to "android")).toTypedArray()))
        return r.jsonObject["token"]!!.jsonPrimitive.content to r.field<User>("user")
    }

    suspend fun me(): User = call("GET", "auth/me").data()
    suspend fun logout() { runCatching { call("POST", "auth/logout") } }
    suspend fun resendVerification(): String = call("POST", "auth/email/resend").jsonObject["message"]?.jsonPrimitive?.contentOrNull ?: "পাঠানো হয়েছে"
    suspend fun forgotPassword(email: String): String =
        call("POST", "auth/forgot-password", body = obj("email" to email.trim())).jsonObject["message"]?.jsonPrimitive?.contentOrNull ?: "পাঠানো হয়েছে"

    // Catalog
    suspend fun settings(): Map<String, String?> =
        call("GET", "settings").jsonObject["data"]!!.jsonObject.mapValues { runCatching { it.value.jsonPrimitive.contentOrNull }.getOrNull() }
    suspend fun categories(): List<Category> = call("GET", "categories").data()
    suspend fun products(page: Int = 1, search: String? = null, category: String? = null): Page<Product> {
        val r = call("GET", "products", mapOf("page" to page.toString(), "search" to search, "category" to category, "per_page" to "20"))
        val meta = r.jsonObject["meta"]?.jsonObject
        return Page(
            r.data<List<Product>>(),
            meta?.get("current_page")?.jsonPrimitive?.contentOrNull?.toIntOrNull() ?: page,
            meta?.get("last_page")?.jsonPrimitive?.contentOrNull?.toIntOrNull() ?: page,
        )
    }
    suspend fun product(slug: String): Product = call("GET", "products/$slug").data()
    suspend fun quote(slug: String, qty: Int): Pricing = call("GET", "products/$slug/quote", mapOf("qty" to qty.toString())).data()

    // Orders
    suspend fun orderOptions(): OrderOptions = call("GET", "orders/options").data()
    suspend fun orders(): List<Order> = call("GET", "orders").data()
    suspend fun order(number: String): Order = call("GET", "orders/$number").data()
    suspend fun placeOrder(lines: List<Triple<Long, Long?, Int>>, shipping: Map<String, String>, payment: String, note: String?): Order {
        val items = kotlinx.serialization.json.JsonArray(lines.map { (id, v, q) -> obj("product_id" to id, "variant_id" to v, "quantity" to q) })
        val body = obj(
            "items" to items,
            "shipping_name" to shipping["name"], "shipping_phone" to shipping["phone"],
            "shipping_address" to shipping["address"], "shipping_city" to shipping["city"]?.ifBlank { null },
            "shipping_area" to shipping["area"], "payment_method" to payment,
            "customer_note" to note?.ifBlank { null },
        )
        return call("POST", "orders", body = body).data()
    }

    // Rewards
    suspend fun points(): Points = call("GET", "points").data()
    suspend fun wallet(): Wallet = call("GET", "wallet").data()
    suspend fun rewards(): List<Reward> = call("GET", "rewards").data()
    suspend fun claims(): List<Claim> = call("GET", "reward-claims").data()
    suspend fun claim(rewardId: Long): Claim = call("POST", "rewards/$rewardId/claim").data()
}
