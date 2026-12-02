import { Tabs } from 'expo-router'
import { useTranslation } from 'react-i18next'
import { colors, familyFor, fontSize } from '../../src/theme/tokens.js'
import { useLang } from '../../src/components/ui.js'
import { AppTabBar } from '../../src/components/AppTabBar.js'
import { useTabBarLayout } from '../../src/theme/layout.js'
import { useSession } from '../../src/context/SessionContext.js'
import { useNotifications } from '../../src/context/NotificationsContext.js'

export default function TabsLayout() {
  const { t } = useTranslation()
  const { user } = useSession()
  const managesTeam = Boolean(user?.managesTeam)
  const { unreadCount } = useNotifications()
  const language = useLang()
  const fontFamily = familyFor(language, 'medium')
  const tabBar = useTabBarLayout()

  return (
    <Tabs
      tabBar={(props) => <AppTabBar {...props} unreadCount={unreadCount} />}
      safeAreaInsets={{ bottom: 0 }}
      screenOptions={{
        headerStyle: { backgroundColor: colors.surface },
        headerTintColor: colors.heading,
        headerTitleStyle: { fontFamily, fontSize: fontSize.lg, color: colors.heading },
        headerShadowVisible: false,
        sceneStyle: { backgroundColor: colors.background },
        tabBarStyle: {
          position: 'absolute',
          left: 0,
          right: 0,
          bottom: 0,
          height: tabBar.height,
          paddingTop: 0,
          paddingBottom: 0,
          backgroundColor: colors.surface,
          borderTopColor: colors.border,
          elevation: 0,
        },
        tabBarActiveTintColor: colors.primary,
        tabBarInactiveTintColor: colors.textSubtle,
      }}
    >
      <Tabs.Screen
        name="index"
        options={{
          title: t('tabs.home'),
          tabBarTestID: 'tab-home',
        }}
      />
      <Tabs.Screen
        name="entry"
        options={{
          title: t('tabs.entry'),
          tabBarTestID: 'tab-entry',
        }}
      />
      <Tabs.Screen
        name="team"
        options={{
          title: t('tabs.team'),
          headerShown: false,
          href: managesTeam ? '/(tabs)/team' : null,
          tabBarTestID: 'tab-team',
        }}
      />
      <Tabs.Screen
        name="announcement"
        options={{
          title: t('tabs.announcement'),
          headerShown: false,
          tabBarTestID: 'tab-announcement',
        }}
      />
      <Tabs.Screen
        name="profile"
        options={{
          title: t('tabs.profile'),
          tabBarTestID: 'tab-profile',
        }}
      />
      <Tabs.Screen
        name="notifications"
        options={{
          href: '/notifications',
          title: t('notify.centre'),
        }}
      />
    </Tabs>
  )
}
