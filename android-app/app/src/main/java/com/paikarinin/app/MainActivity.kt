package com.paikarinin.app

import android.net.Uri
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.SystemBarStyle
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.consumeWindowInsets
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.padding
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ReceiptLong
import androidx.compose.material.icons.filled.GridView
import androidx.compose.material.icons.filled.Home
import androidx.compose.material.icons.filled.Person
import androidx.compose.material.icons.filled.ShoppingCart
import androidx.compose.material3.Badge
import androidx.compose.material3.BadgedBox
import androidx.compose.material3.Icon
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.NavigationBarItemDefaults
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.navigation.NavGraph.Companion.findStartDestination
import androidx.navigation.NavHostController
import androidx.navigation.NavType
import androidx.navigation.compose.NavHost
import androidx.navigation.compose.composable
import androidx.navigation.compose.currentBackStackEntryAsState
import androidx.navigation.compose.rememberNavController
import androidx.navigation.navArgument
import com.paikarinin.app.ui.AccountScreen
import com.paikarinin.app.ui.CartScreen
import com.paikarinin.app.ui.CategoriesScreen
import com.paikarinin.app.ui.CheckoutScreen
import com.paikarinin.app.ui.HomeScreen
import com.paikarinin.app.ui.LoginScreen
import com.paikarinin.app.ui.Maroon
import com.paikarinin.app.ui.MaroonSoft
import com.paikarinin.app.ui.Muted
import com.paikarinin.app.ui.OrderDetailScreen
import com.paikarinin.app.ui.OrdersScreen
import com.paikarinin.app.ui.PaikarininTheme
import com.paikarinin.app.ui.PointsScreen
import com.paikarinin.app.ui.ProductScreen
import com.paikarinin.app.ui.RegisterScreen
import com.paikarinin.app.ui.WalletScreen

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge(
            statusBarStyle = SystemBarStyle.dark(android.graphics.Color.rgb(0x80, 0, 0)),
            navigationBarStyle = SystemBarStyle.light(android.graphics.Color.WHITE, android.graphics.Color.WHITE),
        )
        AppState.init(applicationContext)
        setContent { PaikarininTheme { App() } }
    }
}

private data class Tab(val route: String, val label: String, val icon: ImageVector)

private val tabs = listOf(
    Tab("home", "হোম", Icons.Filled.Home),
    Tab("categories", "ক্যাটাগরি", Icons.Filled.GridView),
    Tab("cart", "কার্ট", Icons.Filled.ShoppingCart),
    Tab("orders", "অর্ডার", Icons.AutoMirrored.Filled.ReceiptLong),
    Tab("account", "অ্যাকাউন্ট", Icons.Filled.Person),
)

@Composable
fun App() {
    val nav = rememberNavController()
    val entry by nav.currentBackStackEntryAsState()
    val route = entry?.destination?.route
    val start = androidx.compose.runtime.remember { if (AppState.loggedIn) "home" else "login" }

    // Refresh the profile (verification / price access may have changed since last time).
    LaunchedEffect(AppState.loggedIn) {
        if (AppState.loggedIn) runCatching { Api.me() }.onSuccess { AppState.updateUser(it) }
    }

    Scaffold(contentWindowInsets = WindowInsets(0, 0, 0, 0), bottomBar = {
        if (tabs.any { it.route == route }) NavigationBar(containerColor = Color.White) {
            tabs.forEach { t ->
                NavigationBarItem(
                    selected = route == t.route,
                    onClick = { nav.goTab(t.route) },
                    icon = {
                        if (t.route == "cart" && AppState.cart.isNotEmpty()) BadgedBox(badge = { Badge { Text(AppState.cart.size.bn()) } }) { Icon(t.icon, null) }
                        else Icon(t.icon, null)
                    },
                    label = { Text(t.label) },
                    colors = NavigationBarItemDefaults.colors(
                        selectedIconColor = Maroon, selectedTextColor = Maroon, indicatorColor = MaroonSoft,
                        unselectedIconColor = Muted, unselectedTextColor = Muted,
                    ),
                )
            }
        }
    }) { pad ->
        Box(Modifier.padding(pad).consumeWindowInsets(pad)) {
            NavHost(nav, startDestination = start) {
                composable("login") {
                    LoginScreen(
                        onDone = { nav.navigate("home") { popUpTo(0) } },
                        onRegister = { nav.navigate("register") },
                        onSkip = { nav.navigate("home") { popUpTo(0) } },
                    )
                }
                composable("register") { RegisterScreen(onBack = { nav.popBackStack() }, onDone = { nav.navigate("home") { popUpTo(0) } }) }
                composable("home") { HomeScreen(openProduct = { nav.navigate("product/$it") }) }
                composable("categories") {
                    CategoriesScreen { c -> nav.navigate("category/${c.slug}?name=${Uri.encode(c.name)}") }
                }
                composable(
                    "category/{slug}?name={name}",
                    arguments = listOf(navArgument("slug") { type = NavType.StringType }, navArgument("name") { type = NavType.StringType; defaultValue = "" }),
                ) { e ->
                    HomeScreen(
                        openProduct = { nav.navigate("product/$it") },
                        initialCategory = e.arguments?.getString("slug"),
                        title = e.arguments?.getString("name")?.ifBlank { null } ?: "ক্যাটাগরি",
                        onBack = { nav.popBackStack() },
                    )
                }
                composable("product/{slug}") { e ->
                    ProductScreen(
                        slug = e.arguments?.getString("slug").orEmpty(),
                        onBack = { nav.popBackStack() },
                        openCart = { nav.goTab("cart") },
                        needLogin = { nav.navigate("login") },
                    )
                }
                composable("cart") {
                    CartScreen(
                        onCheckout = { if (AppState.loggedIn) nav.navigate("checkout") else nav.navigate("login") },
                        onShop = { nav.goTab("home") },
                    )
                }
                composable("checkout") {
                    CheckoutScreen(onBack = { nav.popBackStack() }, onPlaced = { num ->
                        nav.goTab("orders")
                        nav.navigate("order/$num")
                    })
                }
                composable("orders") {
                    if (AppState.loggedIn) OrdersScreen { nav.navigate("order/$it") }
                    else AccountScreen({}, {}, {}, openLogin = { nav.navigate("login") })
                }
                composable("order/{number}") { e -> OrderDetailScreen(e.arguments?.getString("number").orEmpty()) { nav.popBackStack() } }
                composable("account") {
                    AccountScreen(
                        openPoints = { nav.navigate("points") },
                        openWallet = { nav.navigate("wallet") },
                        openOrders = { nav.goTab("orders") },
                        openLogin = { nav.navigate("login") },
                    )
                }
                composable("points") { PointsScreen(onBack = { nav.popBackStack() }, openWallet = { nav.navigate("wallet") }) }
                composable("wallet") { WalletScreen(onBack = { nav.popBackStack() }) }
            }
        }
    }
}

private fun NavHostController.goTab(route: String) {
    navigate(route) {
        popUpTo(graph.findStartDestination().id) { saveState = true }
        launchSingleTop = true
        restoreState = true
    }
}
