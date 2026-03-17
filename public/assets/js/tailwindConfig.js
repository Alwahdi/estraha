tailwind.config = {
    darkMode: 'class',
    theme: {
        extend: {
            minHeight: {
                'screen-minus-20': 'calc(100vh - 20px)',
                'screen-minus-30': 'calc(100vh - 30px)',
                'screen-minus-200': 'calc(100vh - 200px)',

              },
            colors: {
                gold: {
                    100: '#F9F1D8',
                    300: '#EAD69E',
                    400: '#D4AF37',
                    500: '#C5A059',
                    600: '#B48E3D',
                    glow: '#FFD700'
                },
                night: {
                    900: '#020617',
                    800: '#0F172A',
                    700: '#1E293B',
                    light: '#1e1b4b'
                },
                emerald: {
                    deep: '#064E3B'
                },
                primary: '#D4AF37',
                dark: '#0F172A',
                darker: '#020617'
            },
            fontFamily: {
                sans: ['Tajawal', 'sans-serif'],
                serif: ['Amiri', 'serif'],
            },
            backgroundImage: {
                'islamic-pattern': "url('/estraha/assets/images/patterns/arabesque.png')",
                'gradient-radial': 'radial-gradient(var(--tw-gradient-stops))',
            },
            animation: {
                'swing': 'swing 3s ease-in-out infinite alternate',
                'float': 'float 6s ease-in-out infinite',
                'twinkle': 'twinkle 4s ease-in-out infinite',
            },
            keyframes: {
                swing: {
                    '0%': { transform: 'rotate(3deg)' },
                    '100%': { transform: 'rotate(-3deg)' },
                },
                float: {
                    '0%, 100%': { transform: 'translateY(0)' },
                    '50%': { transform: 'translateY(-20px)' },
                },
                twinkle: {
                    '0%, 100%': { opacity: 0.3 },
                    '50%': { opacity: 1 },
                }
            }
        }
    }
}