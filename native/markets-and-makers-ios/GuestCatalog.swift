import Foundation
import CoreLocation

enum Shelf: String, CaseIterable, Identifiable {
    case makers, products, markets, videos

    var id: String { rawValue }

    var title: String {
        switch self {
        case .products: return "Shop"
        case .videos: return "Watch"
        default: return rawValue.capitalized
        }
    }

    var symbol: String {
        switch self {
        case .makers: return "person.2"
        case .products: return "bag"
        case .markets: return "storefront"
        case .videos: return "play.rectangle"
        }
    }
}

struct GuestCard: Decodable, Identifiable {
    let id: String
    let title: String
    let subtitle: String
    let detail: String?
    let image: String?
    let path: String
    let stream: String?
    let format: String?
    let priceCents: Int?
    let latitude: Double?
    let longitude: Double?

    var pin: CLLocationCoordinate2D? {
        guard let latitude, let longitude else { return nil }
        let point = CLLocationCoordinate2D(latitude: latitude, longitude: longitude)
        return CLLocationCoordinate2DIsValid(point) ? point : nil
    }

    var webURL: URL? {
        guard ["/makers/", "/products/", "/markets/", "/shop/", "/shop?", "/watch/"].contains(where: { path.hasPrefix($0) }) else {
            return nil
        }
        return GuestCatalog.localURL(path)
    }

    var filmURL: URL? {
        guard let stream, stream.hasPrefix("/watch/"), stream.hasSuffix("/film") else { return nil }
        return GuestCatalog.localURL(stream)
    }

    var imageURL: URL? {
        guard let image else { return nil }
        if image.hasPrefix("/") { return GuestCatalog.localURL(image) }
        guard let url = URL(string: image), url.scheme == "https", url.port == nil,
              url.user == nil, url.password == nil,
              ["cdn.shopify.com", "theforestrystudio.com"].contains(url.host ?? "") else { return nil }
        return url
    }
}

struct GuestPage: Decodable {
    let version: Int
    let section: String
    let page: Int
    let next: Int?
    let items: [GuestCard]
}

enum GuestCatalog {
    private static let origin = URL(string: "https://marketsandmakers.com")!
    private static let session: URLSession = {
        let config = URLSessionConfiguration.ephemeral
        config.httpShouldSetCookies = false
        config.httpCookieStorage = nil
        config.urlCredentialStorage = nil
        config.timeoutIntervalForRequest = 18
        return URLSession(configuration: config)
    }()

    static func localURL(_ path: String) -> URL? {
        guard path.hasPrefix("/"), !path.hasPrefix("//"), !path.contains("\\"),
              let url = URL(string: path, relativeTo: origin)?.absoluteURL,
              url.scheme == "https", url.host == origin.host, url.port == nil, url.user == nil, url.password == nil else {
            return nil
        }
        return url
    }

    static func load(_ shelf: Shelf, term: String, format: String, page: Int) async throws -> GuestPage {
        var endpoint = URLComponents(url: origin.appendingPathComponent("api/v1/browse"), resolvingAgainstBaseURL: false)!
        var parameters = [
            URLQueryItem(name: "section", value: shelf.rawValue),
            URLQueryItem(name: "page", value: String(page))
        ]
        if !term.isEmpty { parameters.append(URLQueryItem(name: "q", value: String(term.prefix(100)))) }
        if shelf == .videos && !format.isEmpty { parameters.append(URLQueryItem(name: "format", value: format)) }
        endpoint.queryItems = parameters
        guard let url = endpoint.url else { throw URLError(.badURL) }
        var request = URLRequest(url: url)
        request.setValue("application/json", forHTTPHeaderField: "Accept")
        let (data, response) = try await session.data(for: request)
        guard let http = response as? HTTPURLResponse, http.statusCode == 200,
              http.url?.host == origin.host, http.url?.scheme == "https" else { throw URLError(.badServerResponse) }
        let result = try JSONDecoder().decode(GuestPage.self, from: data)
        guard result.version == 1, result.section == shelf.rawValue, result.page == page,
              result.next == nil || result.next == page + 1 else { throw URLError(.cannotParseResponse) }
        return result
    }
}
