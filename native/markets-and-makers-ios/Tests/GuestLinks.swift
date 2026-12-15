import Foundation

// Pure URL/decoding checks. No simulator, provisioned account or HTTP access required.
@main
enum GuestLinks {
    static func main() throws {
        let accepted = [
            "/makers/oak-studio", "/markets/saturday-fair", "/products/blue-mug",
            "/shop/goods/oak-studio/soap", "/shop?store_page=2&q=cotton%20shirt#store-product-15",
            "/watch/24"
        ]
        for path in accepted {
            let link = GuestCatalog.pageURL(path)
            precondition(link?.absoluteString == "https://marketsandmakers.com" + path, "Unexpected link for \(path)")
        }
        let rejected = [
            "/account", "/organizer", "/watch/24/film", "/watch/24?account=1", "/watch/live",
            "/shop/store/75", "/shop?store_page=1&store_page=3#store-product-2",
            "//example.test/makers/oak", "/makers/../account", "/makers/%2E%2E/account",
            "/products/soap%2Fdetail", "/makers/name#private", "https://example.test/watch/24"
        ]
        for path in rejected {
            precondition(GuestCatalog.pageURL(path) == nil, "Unexpected handoff for \(path)")
        }

        func card(stream: String, image: String) throws -> GuestCard {
            let source = ["id": "video-24", "title": "Pottery", "subtitle": "Oak Studio",
                          "path": "/watch/24", "stream": stream, "image": image]
            return try JSONDecoder().decode(GuestCard.self, from: JSONEncoder().encode(source))
        }
        let playable = try card(stream: "/watch/24/film", image: "/watch/24/poster.jpg")
        precondition(playable.filmURL?.path == "/watch/24/film" && playable.imageURL?.path == "/watch/24/poster.jpg")
        let mismatch = try card(stream: "/watch/25/film", image: "/watch/25/poster.jpg")
        precondition(mismatch.filmURL == nil && mismatch.imageURL == nil)
        let privateMedia = try card(stream: "/account", image: "/account/photo")
        precondition(privateMedia.filmURL == nil && privateMedia.imageURL == nil)
        print("Guest links passed")
    }
}
