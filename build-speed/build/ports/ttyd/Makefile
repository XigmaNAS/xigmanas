PORTNAME=		ttyd
DISTVERSION=	1.7.7
CATEGORIES=		sysutils

MAINTAINER=		zoon01@xigmanas.com
COMMENT=		Program to share your terminal over the web
WWW=			https://github.com/tsl0922/ttyd

# XigmaNAS® contains license files
NO_LICENSES_INSTALL=	yes
NO_LICENSES_DIALOGS=	yes
LICENSE=		MIT
LICENSE_FILE=	${WRKSRC}/LICENSE

BUILD_DEPENDS=	xxd:sysutils/xxd
LIB_DEPENDS=	libjson-c.so:devel/json-c \
				libuv.so:devel/libuv \
				libwebsockets.so:net/libwebsockets

USES=			cmake pkgconfig ssl
USE_GITHUB=		yes
GH_ACCOUNT=		tsl0922

CMAKE_ARGS=		-DCMAKE_DISABLE_FIND_PACKAGE_Git:BOOL=True

do-install:
# XigmaNAS® install
	@echo "Start install to ${XIGMANAS_ROOTFS}"
	@${INSTALL_PROGRAM} -v ${BUILD_WRKSRC}/${PORTNAME} ${XIGMANAS_ROOTFS}${PREFIX}/bin
# libwebsockets loads this library itself, "Add required libraries" does not find it
	@${INSTALL_LIB} -v ${LOCALBASE}/lib/libwebsockets-evlib_uv.so ${XIGMANAS_ROOTFS}${PREFIX}/lib
# XigmaNAS® end install
	@echo "End install to ${XIGMANAS_ROOTFS}"

.include <bsd.port.mk>
