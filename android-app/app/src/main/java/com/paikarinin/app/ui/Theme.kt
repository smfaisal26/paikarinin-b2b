package com.paikarinin.app.ui

import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Typography
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.Font
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.sp
import com.paikarinin.app.R

val Maroon = Color(0xFF800000)
val MaroonDark = Color(0xFF5C0000)
val MaroonSoft = Color(0xFFF6ECEC)
val Ground = Color(0xFFFBF7F5)
val Ink = Color(0xFF2A1A1A)
val Muted = Color(0xFF6B5555)
val Line = Color(0xFFEADCDC)
val AmberBg = Color(0xFFFFF4E5)
val AmberInk = Color(0xFF7A4300)
val GreenBg = Color(0xFFDDF0E1)
val GreenInk = Color(0xFF1F5F2C)
val BlueBg = Color(0xFFDCE8FA)
val BlueInk = Color(0xFF1B4A8A)
val RedBg = Color(0xFFF3DADA)
val RedInk = Color(0xFF7A1010)

val Hind = FontFamily(
    Font(R.font.hind_regular, FontWeight.Normal),
    Font(R.font.hind_medium, FontWeight.Medium),
    Font(R.font.hind_semibold, FontWeight.SemiBold),
    Font(R.font.hind_bold, FontWeight.Bold),
)

private fun t(size: Int, w: FontWeight = FontWeight.Normal) = TextStyle(fontFamily = Hind, fontSize = size.sp, fontWeight = w, lineHeight = (size * 1.4).sp)

private val AppTypography = Typography(
    displaySmall = t(32, FontWeight.Bold),
    headlineSmall = t(24, FontWeight.Bold),
    titleLarge = t(20, FontWeight.Bold),
    titleMedium = t(17, FontWeight.Bold),
    titleSmall = t(15, FontWeight.SemiBold),
    bodyLarge = t(16),
    bodyMedium = t(14),
    bodySmall = t(13),
    labelLarge = t(15, FontWeight.SemiBold),
    labelMedium = t(13, FontWeight.Medium),
    labelSmall = t(12, FontWeight.Medium),
)

@Composable
fun PaikarininTheme(content: @Composable () -> Unit) {
    MaterialTheme(
        colorScheme = lightColorScheme(
            primary = Maroon,
            onPrimary = Color.White,
            primaryContainer = MaroonSoft,
            onPrimaryContainer = Maroon,
            secondary = Maroon,
            background = Ground,
            surface = Color.White,
            onSurface = Ink,
            onBackground = Ink,
            surfaceVariant = Color(0xFFF6F0F0),
            onSurfaceVariant = Muted,
            outline = Color(0xFFD9C9C9),
            outlineVariant = Line,
            error = RedInk,
        ),
        typography = AppTypography,
        content = content,
    )
}
