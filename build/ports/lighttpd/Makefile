PORTNAME=	lighttpd
PORTVERSION=	1.4.85
PORTREVISION=	0
CATEGORIES=	www

COMMENT?=	A secure, fast, compliant, and very flexible Web Server
WWW?=		https://www.lighttpd.net/
MAINTAINER=	zoon01@xigmanas.com

MASTER_SITES=	https://download.lighttpd.net/lighttpd/releases-1.4.x/

LIB_DEPENDS+=	libpcre2-8.so:devel/pcre2 \
		libnettle.so:security/nettle \
		libsqlite3.so:${PORTSDIR}/databases/sqlite3 \
		libmemcached.so:${PORTSDIR}/databases/libmemcached \
		libbrotlicommon.so:archivers/brotli \
		libzstd.so:archivers/zstd

BUILD_DEPENDS=		libxml2>0:textproc/libxml2

GNU_CONFIGURE=	yes
USES=		autoreconf compiler:c11 gmake libtool pkgconfig tar:xz
USE_BZIP2=	yes

OPENSSL_USES=	ssl
OPENSSL_CONFIGURE_WITH=	openssl
OPENSSL_CONFIGURE_ON=	--with-openssl-includes=${OPENSSLINC} --with-openssl-libs=${OPENSSLLIB}

USE_GNOME+=	libxml2

CPPFLAGS+=	-I${LOCALBASE}/include
LDFLAGS+=	-L${LOCALBASE}/lib

.include <bsd.port.options.mk>

CONFIGURE_ARGS+=	--libdir=${PREFIX}/lib/lighttpd --enable-static \
			--sysconfdir=/var/etc/ \
			--enable-lfs \
			--enable-ipv6 \
			--without-mysql \
			--without-ldap \
			--with-openssl \
			--with-brotli \
			--without-lua \
			--without-bzip2 \
			--with-zstd \
			--with-webdav-props \
			--with-webdav-locks

do-install:

# XigmaNAS® Install
	@echo "Start install to ${XIGMANAS_ROOTFS}"
	@${INSTALL_PROGRAM} -v ${WRKSRC}/src/lighttpd ${XIGMANAS_ROOTFS}/usr/local/sbin

	@${MKDIR} -v ${XIGMANAS_ROOTFS}/usr/local/lib/lighttpd
	@${INSTALL_PROGRAM} -v ${WRKSRC}/src/.libs/mod_accesslog.so ${XIGMANAS_ROOTFS}/usr/local/lib/lighttpd
	@${INSTALL_PROGRAM} -v ${WRKSRC}/src/.libs/mod_ajp13.so ${XIGMANAS_ROOTFS}/usr/local/lib/lighttpd
	@${INSTALL_PROGRAM} -v ${WRKSRC}/src/.libs/mod_auth.so ${XIGMANAS_ROOTFS}/usr/local/lib/lighttpd
	@${INSTALL_PROGRAM} -v ${WRKSRC}/src/.libs/mod_authn_file.so ${XIGMANAS_ROOTFS}/usr/local/lib/lighttpd
	@${INSTALL_PROGRAM} -v ${WRKSRC}/src/.libs/mod_cgi.so ${XIGMANAS_ROOTFS}/usr/local/lib/lighttpd
	@${INSTALL_PROGRAM} -v ${WRKSRC}/src/.libs/mod_deflate.so ${XIGMANAS_ROOTFS}/usr/local/lib/lighttpd
	@${INSTALL_PROGRAM} -v ${WRKSRC}/src/.libs/mod_dirlisting.so ${XIGMANAS_ROOTFS}/usr/local/lib/lighttpd
	@${INSTALL_PROGRAM} -v ${WRKSRC}/src/.libs/mod_extforward.so ${XIGMANAS_ROOTFS}/usr/local/lib/lighttpd
	@${INSTALL_PROGRAM} -v ${WRKSRC}/src/.libs/mod_h2.so ${XIGMANAS_ROOTFS}/usr/local/lib/lighttpd
	@${INSTALL_PROGRAM} -v ${WRKSRC}/src/.libs/mod_openssl.so ${XIGMANAS_ROOTFS}/usr/local/lib/lighttpd
	@${INSTALL_PROGRAM} -v ${WRKSRC}/src/.libs/mod_proxy.so ${XIGMANAS_ROOTFS}/usr/local/lib/lighttpd
	@${INSTALL_PROGRAM} -v ${WRKSRC}/src/.libs/mod_rrdtool.so ${XIGMANAS_ROOTFS}/usr/local/lib/lighttpd
	@${INSTALL_PROGRAM} -v ${WRKSRC}/src/.libs/mod_sockproxy.so ${XIGMANAS_ROOTFS}/usr/local/lib/lighttpd
	@${INSTALL_PROGRAM} -v ${WRKSRC}/src/.libs/mod_ssi.so ${XIGMANAS_ROOTFS}/usr/local/lib/lighttpd
	@${INSTALL_PROGRAM} -v ${WRKSRC}/src/.libs/mod_status.so ${XIGMANAS_ROOTFS}/usr/local/lib/lighttpd
	@${INSTALL_PROGRAM} -v ${WRKSRC}/src/.libs/mod_userdir.so ${XIGMANAS_ROOTFS}/usr/local/lib/lighttpd
	@${INSTALL_PROGRAM} -v ${WRKSRC}/src/.libs/mod_vhostdb.so ${XIGMANAS_ROOTFS}/usr/local/lib/lighttpd
	@${INSTALL_PROGRAM} -v ${WRKSRC}/src/.libs/mod_webdav.so ${XIGMANAS_ROOTFS}/usr/local/lib/lighttpd
	@${INSTALL_PROGRAM} -v ${WRKSRC}/src/.libs/mod_wstunnel.so ${XIGMANAS_ROOTFS}/usr/local/lib/lighttpd
# XigmaNAS® end install
	@echo "End install to ${XIGMANAS_ROOTFS}"

# FreeBSD 14 ships OpenSSL 3.0, which is end-of-life upstream. Build lighttpd against 3.5
# (LTS) from ports, installed apart so that the other ports keep building against base.
.if ${OSVERSION} < 1500000
OPENSSL35=	${LOCALBASE}/openssl35
OPENSSL35_PORT=	${PORTSDIR}/security/openssl
OPENSSL35_MAKE=	${SETENVI} PATH=${PATH} UNAME_r=${:!uname -r!} UNAME_v="${:!uname -v!}" ${MAKE} -C ${OPENSSL35_PORT} PREFIX=${OPENSSL35} BATCH=yes
CONFIGURE_ARGS+=	--with-openssl-includes=${OPENSSL35}/include \
			--with-openssl-libs=${OPENSSL35}/lib
LDFLAGS+=	-Wl,-rpath,${OPENSSL35}/lib

# Install OpenSSL again when the version of the port changes, so that its fixes arrive.
pre-configure:
	@want=`${OPENSSL35_MAKE} -V PKGVERSION`; \
	if [ ! -e ${OPENSSL35}/lib/libssl.so ] || [ "`cat ${OPENSSL35}/.port-version 2>/dev/null`" != "$$want" ]; then \
		if [ -e ${LOCALBASE}/lib/libssl.so ]; then \
			${ECHO_MSG} "Remove the openssl package from ${LOCALBASE} before building lighttpd."; exit 1; \
		fi; \
		${OPENSSL35_MAKE} clean deinstall install clean && ${ECHO_CMD} "$$want" > ${OPENSSL35}/.port-version; \
	fi
.endif

.include <bsd.port.mk>
